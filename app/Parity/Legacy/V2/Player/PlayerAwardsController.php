<?php

/*
 * Frozen copy of app/Http/Controllers/V2/Player/PlayerAwardsController.php before the analyticaldb port (MySQL path only), for
 * php artisan analyticaldb:parity. Caching off, counted up to the newest game. Delete with the parity command.
 */

namespace App\Parity\Legacy\V2\Player;

use App\Http\Controllers\Controller;
use App\Models\Award;
use App\Models\GameType;
use App\Models\Map;
use App\Parity\Legacy\V2\Player\Concerns\IncrementalPlayerCache;
use App\Rules\DateInputValidation;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputByIDValidation;
use App\Rules\RoleInputValidation;
use App\Rules\SeasonInputValidation;
use App\Services\GlobalQueryService;
use App\Support\GlobalCacheKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PlayerAwardsController extends Controller
{
    use IncrementalPlayerCache;

    private const CACHE_TTL_SECONDS = 1200;

    private const CACHE_VERSION = 2;

    // Replays before this have no match awards recorded
    private const AWARD_TRACKING_REPLAY_ID = 10355545;

    public function show(Request $request, $battletag, $blizz_id, $region)
    {
        $validationRules = [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
        ];

        $validator = Validator::make(compact('battletag', 'blizz_id', 'region'), $validationRules);

        if ($validator->fails()) {
            if (config('app.env') === 'production') {
                return \Redirect::to('/');
            } else {
                return [
                    'data' => $request->all(),
                    'status' => 'failure to validate inputs',
                ];
            }
        }

        return view('Player.awards')->with([
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'playerloadsetting' => $this->globalDataService->getPlayerLoadSettings(),
            'gametypedefault' => $this->globalDataService->getPlayerGameTypeDefault(),
            'battletag' => $battletag,
            'blizz_id' => $blizz_id,
            'region' => $region,
            'filters' => $this->globalDataService->getFilterData(),
            'patreon' => $this->globalDataService->checkIfSiteFlair($blizz_id, $region),
        ]);
    }

    private function validationRules(): array
    {
        return [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
            'game_type' => ['required', new GameTypeInputValidation],
            'hero' => ['sometimes', 'nullable', new HeroInputByIDValidation],
            'role' => ['sometimes', 'nullable', new RoleInputValidation],
            'game_map' => ['sometimes', 'nullable', new GameMapInputValidation],
            'season' => ['sometimes', 'nullable', new SeasonInputValidation],
            'start_date' => ['sometimes', 'nullable', new DateInputValidation],
            'end_date' => ['sometimes', 'nullable', new DateInputValidation],
        ];
    }

    /**
     * Every game with one award under the same filters, newest first.
     */
    public function getAwardGames(Request $request)
    {
        $validator = Validator::make($request->all(), array_merge($this->validationRules(), [
            // Without one, every award: the page's Recent Awards
            'award_id' => 'nullable|integer',
            'pagination_page' => 'required|integer|min:1',
            // The site's Recent Awards asks for 8; the API keeps 100
            'per_page' => 'nullable|integer|in:8,100',
        ]));

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $lookups = $this->rowLookups();

        return $this->baseQuery($request)
            ->when($request['award_id'], fn ($query) => $query->where('scores.match_award', $request['award_id']),
                fn ($query) => $query->whereIn('scores.match_award', $lookups['awards']->keys()->all()))
            ->select('replay.replayID', 'replay.game_date', 'replay.game_type', 'replay.game_map', 'player.hero', 'player.winner', 'scores.match_award')
            ->orderByDesc('replay.replayID')
            ->paginate((int) ($request['per_page'] ?? 100), ['*'], 'page', $request['pagination_page'])
            ->through(fn ($row) => $this->formatAwardRow($row, $lookups));
    }

    public function getData(Request $request)
    {
        $validator = Validator::make($request->all(), $this->validationRules());

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        if (! false) {
            return response()->json($this->executeGetData($request));
        }

        $paramsHash = $this->paramsHash($request);

        $state = $this->currentState(
            $paramsHash,
            (int) $request['blizz_id'],
            (int) $request['region'],
            fn ($query) => $this->applyFilters($query, $request),
            $this->fetchAwards($request),
            $this->mergeAwards(...)
        );

        if ($state !== null) {
            return response()->json($this->awardsResponse($state));
        }

        if (! $this->globalDataService->isGlobalAsyncEnabled()) {
            return response()->json($this->executeGetData($request));
        }

        return app(GlobalQueryService::class)->dispatchAsync(
            'PlayerAwardsData|'.$paramsHash,
            static::class,
            'executeGetData',
            $request->all(),
            self::CACHE_TTL_SECONDS
        );
    }

    public function executeGetData(Request $request)
    {
        $state = $this->buildState(
            $this->paramsHash($request),
            (int) $request['blizz_id'],
            (int) $request['region'],
            $this->fetchAwards($request),
            $this->mergeAwards(...)
        );

        return $this->awardsResponse($state);
    }

    // Games, award counts and the newest 5 award games among the player's games added after $since up to $until
    private function fetchAwards(Request $request): callable
    {
        return function (?string $since, string $until) use ($request) {
            $awardIds = Award::pluck('award_id')->all();
            $added = fn () => $this->baseQuery($request)
                ->when($since, fn ($query) => $query->where('replay.date_added', '>', $since))
                ->where('replay.date_added', '<=', $until);

            return [
                'total_games' => $added()->count(),
                'counts' => $added()
                    ->whereIn('scores.match_award', $awardIds)
                    ->groupBy('scores.match_award')
                    ->select('scores.match_award', DB::raw('COUNT(*) AS total'))
                    ->pluck('total', 'match_award')
                    ->map(fn ($total) => (int) $total)
                    ->all(),
                'recent' => $added()
                    ->whereIn('scores.match_award', $awardIds)
                    ->select('replay.replayID', 'replay.game_date', 'replay.game_type', 'replay.game_map', 'player.hero', 'player.winner', 'scores.match_award')
                    ->orderByDesc('replay.replayID')
                    ->limit(5)
                    ->get()
                    ->map(fn ($row) => (array) $row)
                    ->all(),
            ];
        };
    }

    private function mergeAwards(?array $state, array $added): array
    {
        $state ??= ['total_games' => 0, 'counts' => [], 'recent' => []];

        $state['total_games'] += $added['total_games'];

        foreach ($added['counts'] as $awardId => $count) {
            $state['counts'][$awardId] = ($state['counts'][$awardId] ?? 0) + $count;
        }

        // Late games can carry lower replayIDs, so sort the union rather than prepend
        $state['recent'] = collect($state['recent'])
            ->concat($added['recent'])
            ->sortByDesc('replayID')
            ->take(5)
            ->values()
            ->all();

        return $state;
    }

    private function awardsResponse(array $state): array
    {
        $lookups = $this->rowLookups();
        $totalGames = $state['total_games'];

        $awardTotals = $lookups['awards']->map(function ($award) use ($state, $totalGames) {
            $count = (int) ($state['counts'][$award->award_id] ?? 0);

            return [
                'award_id' => $award->award_id,
                'title' => $award->title,
                'icon' => $award->icon,
                'description' => $award->description,
                'count' => $count,
                'rate' => $totalGames > 0 ? round(($count / $totalGames) * 100, 2) : 0,
            ];
        })->sortByDesc('count')->values();

        $recentAwards = collect($state['recent'])
            ->map(fn ($row) => $this->formatAwardRow((object) $row, $lookups));

        return [
            'total_games' => $totalGames,
            'awards' => $awardTotals,
            'recent_awards' => $recentAwards,
        ];
    }

    private function rowLookups(): array
    {
        return [
            'game_types' => $this->globalDataService->getGameTypeIDtoString(),
            'maps' => Map::all()->keyBy('map_id'),
            'heroes' => $this->globalDataService->getHeroes()->keyBy('id'),
            'awards' => Award::all()->keyBy('award_id'),
        ];
    }

    private function formatAwardRow($row, array $lookups): array
    {
        return [
            'replayID' => $row->replayID,
            'game_date' => $row->game_date,
            'game_type' => $lookups['game_types'][$row->game_type],
            'game_map' => $lookups['maps'][$row->game_map],
            'hero' => $lookups['heroes'][$row->hero],
            'winner' => $row->winner,
            'award' => $lookups['awards'][$row->match_award],
        ];
    }

    private function baseQuery(Request $request)
    {
        $gameType = GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->toArray();
        $gameMap = $request['game_map'] ? Map::whereIn('name', (array) $request['game_map'])->pluck('map_id')->toArray() : null;
        $hero = $request['hero'];
        $role = $request['role'];

        return DB::table('replay')
            ->join('player', 'player.replayID', '=', 'replay.replayID')
            ->join('scores', function ($join) {
                $join->on('scores.replayID', '=', 'replay.replayID')
                    ->on('scores.battletag', '=', 'player.battletag');
            })
            ->join('heroes', 'heroes.id', '=', 'player.hero')
            ->where('player.blizz_id', $request['blizz_id'])
            ->where('replay.region', $request['region'])
            ->where('replay.replayID', '>', self::AWARD_TRACKING_REPLAY_ID)
            ->tap(fn ($query) => $this->globalDataService->excludeDuplicateReplays($query))
            ->whereIn('replay.game_type', $gameType)
            ->when(! is_null($hero), function ($query) use ($hero) {
                return $query->where('player.hero', $hero);
            })
            ->when(! is_null($role), function ($query) use ($role) {
                return $query->where('heroes.new_role', $role);
            })
            ->when(! is_null($gameMap), function ($query) use ($gameMap) {
                return $query->whereIn('replay.game_map', $gameMap);
            })
            ->tap(function ($query) use ($request) {
                $this->globalDataService->applySeasonsOrDateRange($query, $request['season'], $request['start_date'], $request['end_date']);
            });
    }

    private function paramsHash(Request $request): string
    {
        return hash('sha256', json_encode(GlobalCacheKey::normalize([
            'page' => 'awards',
            'version' => self::CACHE_VERSION,
            'season_dates' => $this->seasonFilterKey($request['season']),
            'blizz_id' => $request['blizz_id'],
            'region' => $request['region'],
            'game_type' => $request['game_type'],
            'hero' => $request['hero'],
            'role' => $request['role'],
            'game_map' => $request['game_map'],
            'season' => $request['season'],
            'start_date' => $request['start_date'],
            'end_date' => $request['end_date'],
        ])));
    }

    // The page's filters on the replay ⨝ player check for newer games
    private function applyFilters($query, Request $request)
    {
        $gameType = GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->toArray();
        $gameMap = $request['game_map'] ? Map::whereIn('name', (array) $request['game_map'])->pluck('map_id')->toArray() : null;
        $hero = $request['hero'];
        $role = $request['role'];

        return $query
            ->where('replay.replayID', '>', self::AWARD_TRACKING_REPLAY_ID)
            ->whereIn('replay.game_type', $gameType)
            ->when(! is_null($hero), fn ($query) => $query->where('player.hero', $hero))
            ->when(! is_null($role), fn ($query) => $query->whereIn('player.hero', DB::table('heroes')->where('new_role', $role)->select('id')))
            ->when(! is_null($gameMap), fn ($query) => $query->whereIn('replay.game_map', $gameMap))
            ->tap(function ($query) use ($request) {
                $this->globalDataService->applySeasonsOrDateRange($query, $request['season'], $request['start_date'], $request['end_date']);
            });
    }
}
