<?php

namespace App\Http\Controllers\Global;

use App\Http\Controllers\Global\Concerns\HandlesAsyncGlobalQueries;
use App\Http\Controllers\Global\Concerns\ResolvesStatChange;
use App\Models\GlobalHeroDraftOrderRealRank;
use App\Models\SeasonGameVersion;
use App\Rules\HeroInputValidation;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbGlobalFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class GlobalDraftController extends GlobalsInputValidationController
{
    use HandlesAsyncGlobalQueries;

    // reads analyticaldb, uncached (HandlesAsyncGlobalQueries)
    public const ANALYTICALDB_PAGE = true;

    use ResolvesStatChange;

    /*
     * The calculator's global_hero_draft_order: Storm League games with all 16 draft rows, each draft row counted
     * 0.2 for every player on the drafting team (their tiers, hero level and result). The first-pick team drafts
     * these slots, bans included.
     */
    public const FIRST_PICK_TEAM_SLOTS = [0, 2, 4, 7, 8, 10, 13, 14];

    public const MINIMUM_PATCH = '2.52.0.81700';

    // Bump when the cached data changes shape or maths, so old entries are skipped.
    private const DRAFT_STATS_CACHE_VERSION = 2;

    public function show(Request $request, $hero = null)
    {
        $validationRules = $this->globalValidationRulesURLParam($request['timeframe_type'], $request['timeframe']);

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            if (config('app.env') === 'production') {
                return \Redirect::to('/');
            } else {
                return [
                    'data' => $request->all(),
                    'errors' => $validator->errors()->all(),
                    'status' => 'failure to validate inputs',
                ];
            }
        }

        if (! is_null($hero)) {
            $validationRules = [
                'hero' => ['required', new HeroInputValidation],
            ];

            $validator = Validator::make(['hero' => $hero], $validationRules);

            if ($validator->fails()) {
                if (config('app.env') === 'production') {
                    return \Redirect::to('/');
                } else {
                    return [
                        'data' => $request->all(),
                        'errors' => $validator->errors()->all(),
                        'status' => 'failure to validate inputs',
                    ];
                }
            }
        }
        $userinput = $this->globalDataService->getHeroModel($request['hero']);

        return view('Global.Draft.globalDraftStats')
            ->with([
                'heroes' => $this->globalDataService->getHeroes(),
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
                'userinput' => $userinput,
                'filters' => $this->globalDataService->getFilterData(true, self::MINIMUM_PATCH),
                'gametypedefault' => ['sl'], // $this->globalDataService->getGameTypeDefault('multi'),
                'advancedfiltering' => $this->globalDataService->getAdvancedFilterShowDefault(),
                'defaulttimeframetype' => $this->globalDataService->getDefaultTimeframeType(),
                'defaulttimeframe' => [$this->globalDataService->getDefaultTimeframe()],
                'urlparameters' => $request->all(),
            ]);
    }

    public function getDraftData(Request $request)
    {

        // return response()->json($request->all());

        $validationRules = array_merge($this->globalsValidationRules($request['timeframe_type'], $request['timeframe']), [
            'hero' => ['required', new HeroInputValidation],
        ]);

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $gameVersion = $this->globalDataService->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']);
        $gameVersionIDs = SeasonGameVersion::whereIn('game_version', $gameVersion)->pluck('id')->toArray();

        $cacheKey = $this->globalCacheKey('GlobalDraftStats', $gameVersionIDs, $request->all(), self::DRAFT_STATS_CACHE_VERSION);

        return $this->asyncGlobalResponse($request, $cacheKey, $gameVersion, 'executeDraftData');
    }

    public function executeDraftData(Request $request)
    {
        $hero = $this->globalDataService->getHeroFilterValue($request['hero']);
        $gameVersion = $this->globalDataService->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']);
        $gameVersionIDs = SeasonGameVersion::whereIn('game_version', $gameVersion)->pluck('id')->toArray();
        $gameType = $this->globalDataService->getGameTypeFilterValues($request['game_type']);
        $leagueTier = $request['league_tier'];
        $heroLeagueTier = $request['hero_league_tier'];
        $roleLeagueTier = $request['role_league_tier'];
        $gameMap = $this->globalDataService->getGameMapFilterValues($request['game_map']);
        $heroLevel = $request['hero_level'];
        $region = $this->globalDataService->getRegionFilterValues($request['region']);

        $realRank = $request['rank_source'] === 'sl';

        if ($realRank) {
            $data = GlobalHeroDraftOrderRealRank::query()
                ->select('pick_number', 'win_loss')
                ->selectRaw('SUM(count) as games_played')
                ->filterByGameVersion($gameVersionIDs)
                ->filterByRealLeagueTier($this->globalDataService->getRealLeagueTierFilterValues($request['sl_rank']))
                ->filterByGameMap($gameMap)
                ->filterByRegion($region)
                ->filterByHero($hero)
                ->groupBy('pick_number', 'win_loss')
                ->orderBy('pick_number')
                ->orderBy('win_loss')
                ->get();
        } else {
            $filters = new AnalyticalDbGlobalFilters($gameVersionIDs, self::draftGameTypes($gameType), $leagueTier, $heroLeagueTier, $roleLeagueTier, $gameMap, $heroLevel, null, $region);
            $data = AnalyticalDb::rows(
                'SELECT d.pick_number AS pick_number, winner AS win_loss, count() * 0.2 AS games_played FROM hp.games ARRAY JOIN draft_order AS d
                 WHERE '.self::draftWhere($filters).' AND d.hero = '.(int) $hero.'
                 GROUP BY pick_number, win_loss ORDER BY pick_number, win_loss'
            );
        }

        $totalGamesPlayed = $data->sum('games_played');

        // The hero's win rate at each draft slot over the previous period, with the same filters
        $changeData = null;
        $previousIds = $this->previousGameVersionIds($request['timeframe_type'], $request['timeframe']);
        if ($previousIds !== null && $realRank) {
            $changeData = GlobalHeroDraftOrderRealRank::query()
                ->select('pick_number')
                ->selectRaw('SUM(CASE WHEN win_loss = 1 THEN count ELSE 0 END) / SUM(count) * 100 as win_rate')
                ->filterByGameVersion($previousIds)
                ->filterByRealLeagueTier($this->globalDataService->getRealLeagueTierFilterValues($request['sl_rank']))
                ->filterByGameMap($gameMap)
                ->filterByRegion($region)
                ->filterByHero($hero)
                ->groupBy('pick_number')
                ->get()
                ->keyBy('pick_number');
        } elseif ($previousIds !== null) {
            $previous = new AnalyticalDbGlobalFilters($previousIds, self::draftGameTypes($gameType), $leagueTier, $heroLeagueTier, $roleLeagueTier, $gameMap, $heroLevel, null, $region);
            $changeData = AnalyticalDb::rows(
                'SELECT d.pick_number AS pick_number, countIf(winner = 1) / count() * 100 AS win_rate FROM hp.games ARRAY JOIN draft_order AS d
                 WHERE '.self::draftWhere($previous).' AND d.hero = '.(int) $hero.' GROUP BY pick_number'
            )->keyBy('pick_number');
        }

        $data = $data->groupBy('pick_number')->map(function ($group) use ($totalGamesPlayed, $changeData) {
            $firstItem = $group->first();

            $wins = round($group->where('win_loss', 1)->sum('games_played'));
            $losses = round($group->where('win_loss', 0)->sum('games_played'));
            $gamesPlayed = $wins + $losses;

            $winRate = $gamesPlayed > 0 ? round(($wins / $gamesPlayed) * 100, 2) : 0;

            $popularity = $totalGamesPlayed > 0 ? round(($gamesPlayed / $totalGamesPlayed) * 100, 2) : 0;

            $change = $changeData ? $changeData->get($firstItem['pick_number']) : null;

            return [
                'pick_number' => $firstItem['pick_number'],
                'wins' => $wins,
                'losses' => $losses,
                'games_played' => $gamesPlayed,
                'popularity' => $popularity,
                'win_rate' => $winRate,
                'win_rate_change' => $change ? round($winRate - $change->win_rate, 2) : null,
            ];
        })->values()->toArray();

        return $data;
    }

    /** Draft rows only exist for Storm League (game type 5) in the calculator's tables. */
    public static function draftGameTypes($gameType): array
    {
        return array_values(array_intersect(array_map('intval', (array) $gameType), [5])) ?: [-1];
    }

    /** The WHERE for hp.games ARRAY JOIN draft_order AS d: one row per draft row per player on the drafting team. */
    public static function draftWhere(AnalyticalDbGlobalFilters $filters): string
    {
        return $filters->where(mirror: false).' AND length(draft_order) = 16
            AND team = if(d.pick_number IN ('.implode(', ', self::FIRST_PICK_TEAM_SLOTS).'), ifNull(first_pick_team, 0), 1 - ifNull(first_pick_team, 0))';
    }
}
