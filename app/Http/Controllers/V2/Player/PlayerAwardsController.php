<?php

namespace App\Http\Controllers\V2\Player;

use App\Http\Controllers\Controller;
use App\Http\Controllers\V2\Player\Concerns\IncrementalPlayerCache;
use App\Models\Award;
use App\Models\GameType;
use App\Models\Map;
use App\Rules\DateInputValidation;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputByIDValidation;
use App\Rules\RoleInputValidation;
use App\Rules\SeasonInputValidation;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbPlayerFilters;
use App\Support\GlobalCacheKey;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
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
        $perPage = (int) ($request['per_page'] ?? 100);
        $page = (int) $request['pagination_page'];
        $where = $this->analyticalDbWhere($request).' AND '
            .$this->analyticalDbAwardIn($request['award_id'] ? [$request['award_id']] : $lookups['awards']->keys()->all());

        $total = (int) AnalyticalDb::rows('SELECT count() AS total FROM hp.games WHERE '.$where)->first()->total;
        $rows = $total === 0 ? collect() : $this->analyticalDbAwardRows($where, $perPage, ($page - 1) * $perPage);

        // As the query builder's paginate() builds it
        return (new LengthAwarePaginator($rows, $total, $perPage, $page, ['path' => Paginator::resolveCurrentPath(), 'pageName' => 'page']))
            ->through(fn ($row) => $this->formatAwardRow($row, $lookups));
    }

    /** baseQuery on hp.games: its scores join is has_scores, heroes.new_role is the role column */
    private function analyticalDbWhere(Request $request): string
    {
        $where = AnalyticalDbPlayerFilters::where((int) $request['blizz_id'], (int) $request['region'],
            GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->all(),
            $request['season'], $request['start_date'], $request['end_date'])
            .' AND has_scores = 1 AND replay_id > '.self::AWARD_TRACKING_REPLAY_ID;
        if ($request['hero']) {
            $where .= ' AND hero = '.(int) $request['hero'];
        }
        if ($request['role']) {
            $where .= " AND role = '".addslashes($request['role'])."'";
        }
        if ($request['game_map']) {
            $where .= ' AND game_map IN ('.AnalyticalDb::ints(Map::whereIn('name', (array) $request['game_map'])->pluck('map_id')->all()).')';
        }

        return $where;
    }

    // match_award is a string, as scores.match_award is
    private function analyticalDbAwardIn(array $awardIds): string
    {
        return 'match_award IN ('.collect($awardIds)->map(fn ($id) => "'".(int) $id."'")->implode(', ').')';
    }

    // An alias named game_date would replace the column in the WHERE's date filters
    private function analyticalDbAwardRows(string $where, int $limit, int $offset = 0)
    {
        return AnalyticalDb::rows('SELECT replay_id AS replayID, toString(game_date) AS game_date_string, game_type, game_map, hero, winner, match_award
            FROM hp.games WHERE '.$where.' ORDER BY replay_id DESC LIMIT '.$limit.' OFFSET '.$offset)
            ->map(fn ($row) => (object) [
                'replayID' => $row->replayID,
                'game_date' => $row->game_date_string,
                'game_type' => $row->game_type,
                'game_map' => $row->game_map,
                'hero' => $row->hero,
                'winner' => $row->winner,
                'match_award' => $row->match_award,
            ]);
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

        return response()->json($this->awardsResponse($this->analyticalDbAwards($request)));
    }

    /** mergeAwards' state from hp.games, every game at once */
    private function analyticalDbAwards(Request $request): array
    {
        $where = $this->analyticalDbWhere($request);
        $awardWhere = $where.' AND '.$this->analyticalDbAwardIn(Award::pluck('award_id')->all());

        return [
            'total_games' => (int) AnalyticalDb::rows('SELECT count() AS total FROM hp.games WHERE '.$where)->first()->total,
            'counts' => AnalyticalDb::rows('SELECT match_award, count() AS total FROM hp.games WHERE '.$awardWhere.' GROUP BY match_award')
                ->mapWithKeys(fn ($row) => [(int) $row->match_award => (int) $row->total])
                ->all(),
            'recent' => $this->analyticalDbAwardRows($awardWhere, 5)->map(fn ($row) => (array) $row)->all(),
        ];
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
