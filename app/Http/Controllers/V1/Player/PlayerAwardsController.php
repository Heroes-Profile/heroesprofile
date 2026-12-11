<?php

namespace App\Http\Controllers\V1\Player;

use App\Http\Controllers\Controller;
use App\Models\Award;
use App\Models\GameType;
use App\Models\Map;
use App\Models\PlayerStatsCache;
use App\Rules\DateInputValidation;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputByIDValidation;
use App\Rules\RoleInputValidation;
use App\Rules\SeasonInputValidation;
use App\Services\GlobalQueryService;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbPlayerFilters;
use App\Support\GlobalCacheKey;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Validator;

class PlayerAwardsController extends Controller
{
    private const CACHE_TTL_SECONDS = 1200;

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
        $page = $request['pagination_page'] ?: Paginator::resolveCurrentPage('page');
        $where = $this->baseWhere($request).' AND '
            .$this->awardIn($request['award_id'] ? [$request['award_id']] : $lookups['awards']->keys()->all());

        $total = $this->countGames($where);
        $rows = $total ? $this->awardRows($where, $perPage, max(0, ((int) $page - 1) * $perPage)) : collect();

        // As the query builder's paginate() builds it
        return (new LengthAwarePaginator($rows, $total, $perPage, $page, ['path' => Paginator::resolveCurrentPath(), 'pageName' => 'page']))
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

        if (! $this->globalDataService->usesProductionCaching()) {
            return response()->json($this->executeGetData($request));
        }

        $paramsHash = $this->paramsHash($request);

        $dbCache = PlayerStatsCache::where('params_hash', $paramsHash)->first();

        if ($dbCache) {
            $latestReplayId = $this->getLatestReplayId($request);

            if (! $latestReplayId || $dbCache->latest_replayID >= $latestReplayId) {
                return response()->json(json_decode($dbCache->data, true));
            }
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
        $lookups = $this->rowLookups();
        $awards = $lookups['awards'];

        $where = $this->baseWhere($request);
        $awardWhere = $where.' AND '.$this->awardIn($awards->keys()->all());

        $totalGames = $this->countGames($where);

        $awardCounts = AnalyticalDb::rows('SELECT match_award, count() AS total FROM hp.games WHERE '.$awardWhere.' GROUP BY match_award')
            ->pluck('total', 'match_award');

        $awardTotals = $awards->map(function ($award) use ($awardCounts, $totalGames) {
            $count = (int) ($awardCounts[$award->award_id] ?? 0);

            return [
                'award_id' => $award->award_id,
                'title' => $award->title,
                'icon' => $award->icon,
                'description' => $award->description,
                'count' => $count,
                'rate' => $totalGames > 0 ? round(($count / $totalGames) * 100, 2) : 0,
            ];
        })->sortByDesc('count')->values();

        $recentAwards = $this->awardRows($awardWhere, 5)
            ->map(fn ($row) => $this->formatAwardRow($row, $lookups));

        $returnData = [
            'total_games' => $totalGames,
            'awards' => $awardTotals,
            'recent_awards' => $recentAwards,
        ];

        PlayerStatsCache::updateOrCreate(
            ['params_hash' => $this->paramsHash($request)],
            [
                'blizz_id' => $request['blizz_id'],
                'region' => $request['region'],
                'latest_replayID' => $this->getLatestReplayId($request) ?? 0,
                'data' => json_encode($returnData),
            ]
        );

        return $returnData;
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

    /** The player's games with a scores row under the page's filters, as a WHERE on hp.games */
    private function baseWhere(Request $request): string
    {
        $gameType = GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->toArray();
        if (! $gameType) {
            return '0';
        }
        $gameMap = $request['game_map'] ? Map::whereIn('name', (array) $request['game_map'])->pluck('map_id')->toArray() : null;
        $hero = $request['hero'];
        $role = $request['role'];

        $where = AnalyticalDbPlayerFilters::where((int) $request['blizz_id'], (int) $request['region'], $gameType,
            $request['season'], $request['start_date'], $request['end_date'])
            .' AND has_scores = 1 AND replay_id > '.self::AWARD_TRACKING_REPLAY_ID;
        if (! is_null($hero)) {
            $where .= ' AND hero = '.(int) $hero;
        }
        if (! is_null($role)) {
            $where .= " AND role = '".addslashes($role)."'";
        }
        if (! is_null($gameMap)) {
            $where .= $gameMap ? ' AND game_map IN ('.AnalyticalDb::ints($gameMap).')' : ' AND 0';
        }

        return $where;
    }

    // match_award is a string, as scores.match_award is
    private function awardIn(array $awardIds): string
    {
        return $awardIds ? 'match_award IN ('.collect($awardIds)->map(fn ($id) => "'".(int) $id."'")->implode(', ').')' : '0';
    }

    private function countGames(string $where): int
    {
        return (int) AnalyticalDb::rows('SELECT count() AS games FROM hp.games WHERE '.$where)->first()->games;
    }

    // An alias named game_date would replace the column in the WHERE's date filters
    private function awardRows(string $where, int $limit, int $offset = 0)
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

    private function paramsHash(Request $request): string
    {
        return hash('sha256', json_encode(GlobalCacheKey::normalize([
            'page' => 'awards',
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

    private function getLatestReplayId(Request $request): ?int
    {
        return $this->globalDataService->latestPlayerReplayId(
            $request['blizz_id'],
            $request['region'],
            $request['game_type'],
            $request['season'],
            $request['start_date'],
            $request['end_date']
        );
    }
}
