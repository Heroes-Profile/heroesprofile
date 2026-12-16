<?php

namespace App\Http\Controllers\Global;

use App\Http\Controllers\Global\Concerns\HandlesAsyncGlobalQueries;
use App\Http\Controllers\Global\Concerns\ResolvesStatChange;
use App\Models\SeasonGameVersion;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbGlobalFilters;
use App\Support\GameLength;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class GlobalHeroStatsController extends GlobalsInputValidationController
{
    use HandlesAsyncGlobalQueries;

    // reads analyticaldb, uncached (HandlesAsyncGlobalQueries)
    public const ANALYTICALDB_PAGE = true;

    use ResolvesStatChange;

    // Bump when the cached data changes shape or maths, so old entries are skipped.
    private const HERO_STATS_CACHE_VERSION = 1;

    private const BAN_PHASES_CACHE_VERSION = 2;

    // Draft slots (global_hero_draft_order.pick_number) of the first and second ban phases, as the Draft page splits them
    private const FIRST_BAN_SLOTS = [0, 1, 2, 3];

    private const SECOND_BAN_SLOTS = [9, 10];

    public function show(Request $request)
    {

        $validationRules = $this->globalValidationRulesURLParam($request['timeframe_type'], $request['timeframe']);

        // The URL carries group sizes comma-joined.
        $input = $request->all();
        if (isset($input['group_size']) && is_string($input['group_size'])) {
            $input['group_size'] = explode(',', $input['group_size']);
        }

        $validator = Validator::make($input, $validationRules);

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

        return view('Global.Hero.globalHeroStats')
            ->with([
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
                'filters' => $this->globalDataService->getFilterData(true, self::MINIMUM_PATCH),
                'gametypedefault' => $this->globalDataService->getGameTypeDefault('multi'),
                'advancedfiltering' => $this->globalDataService->getAdvancedFilterShowDefault(),
                'defaulttimeframetype' => $this->globalDataService->getDefaultTimeframeType(),
                'defaulttimeframe' => [$this->globalDataService->getDefaultTimeframe()],
                'defaultbuildtype' => $this->globalDataService->getDefaultBuildType(),
                'heroes' => $this->globalDataService->getHeroes(),
                'urlparameters' => $request->all(),
                'herostatsbanphases' => $this->globalDataService->getHeroStatsBanPhases(),
            ]);
    }

    public function getGlobalHeroData(Request $request)
    {
        $validationRules = $this->globalsValidationRules($request['timeframe_type'], $request['timeframe']) + [
            // Ban rate split into the first and second ban phases
            'ban_phases' => 'sometimes|nullable|in:0,1,true,false',
        ];

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $gameVersion = $this->globalDataService->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']);
        $gameVersionIDs = SeasonGameVersion::whereIn('game_version', $gameVersion)->pluck('id')->toArray();
        // The ban phase split has its own version, so it can change without rebuilding the usual responses
        $version = $request->boolean('ban_phases') ? self::BAN_PHASES_CACHE_VERSION : self::HERO_STATS_CACHE_VERSION;
        $cacheKey = $this->globalCacheKey('GlobalHeroStats', $gameVersionIDs, $request->all(), $version);

        return $this->asyncGlobalResponse($request, $cacheKey, $gameVersion, 'executeGlobalHeroData');
    }

    public function executeGlobalHeroData(Request $request)
    {
        $gameVersion = $this->globalDataService->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']);
        $gameVersionIDs = SeasonGameVersion::whereIn('game_version', $gameVersion)->pluck('id')->toArray();
        $gameType = $this->globalDataService->getGameTypeFilterValues($request['game_type']);
        $leagueTier = $request['league_tier'];
        $heroLeagueTier = $request['hero_league_tier'];
        $roleLeagueTier = $request['role_league_tier'];
        $gameMap = $this->globalDataService->getGameMapFilterValues($request['game_map']);
        $heroLevel = $request['hero_level'];
        $mirror = $request['mirror'];
        $region = $this->globalDataService->getRegionFilterValues($request['region']);

        $stats = $this->statColumns($request);
        // The site's stat columns (statfilters) come back as stat_<code> as well; the API's single statfilter only as total_filter_type
        $statColumns = $request->has('statfilters');
        $hero = $this->globalDataService->getHeroFilterValue($request['hero']);
        $role = $request['role'];

        if ($request['rank_source'] === 'sl') {
            return $this->executeGlobalHeroRealRankData($request, $gameVersionIDs, $gameMap, $mirror, $region, $stats, $statColumns, $hero, $role);
        }

        $groupSize = $this->getGroupSizeFilterValues($request['groupsize']);

        $filters = new AnalyticalDbGlobalFilters($gameVersionIDs, $gameType, $leagueTier, $heroLeagueTier, $roleLeagueTier, $gameMap, $heroLevel, $mirror, $region,
            mapLeagueTier: $request['map_league_tier']);
        // The API still ignores its statfilter with a group size, as documented
        if ($groupSize && ! $statColumns) {
            $stats = [];
        }
        [$data, $banData, $phaseData] = $this->analyticalDbHeroData($filters, $stats, $groupSize, $request->boolean('ban_phases'));
        $changeData = $this->heroChangeData($filters, $groupSize, $this->previousGameVersionIds($request['timeframe_type'], $request['timeframe']));

        return $this->combineData($data, $stats, $statColumns, $banData, $changeData, $hero, $role, $phaseData);
    }

    /** Each hero's win rate over the previous period, with the same filters: what win_rate_change compares against */
    private function heroChangeData(AnalyticalDbGlobalFilters $filters, ?array $groupSize, ?array $previousIds)
    {
        if ($previousIds === null) {
            return null;
        }

        $previous = clone $filters;
        $previous->gameVersionIDs = $previousIds;
        $where = $previous->where();
        if ($groupSize) {
            $where .= ' AND stack_size IN ('.AnalyticalDb::ints($groupSize).')';
        }

        return $this->withHeroNames(AnalyticalDb::rows(
            "SELECT hero AS hero_id, countIf(winner = 1) / count() * 100 AS change_win_rate FROM hp.games WHERE $where GROUP BY hero"
        ));
    }

    /**
     * The same three result sets from analyticaldb's hp.games. Rows carry the columns the
     * MySQL queries return, so combineData() is shared.
     */
    private function analyticalDbHeroData(AnalyticalDbGlobalFilters $filters, array $stats, ?array $groupSize, bool $banPhases): array
    {
        $where = $filters->where();
        if ($groupSize) {
            $where .= ' AND stack_size IN ('.AnalyticalDb::ints($groupSize).')';
        }

        $stat = '';
        foreach ($stats as $code) {
            // ClickHouse names are case sensitive (protection_Allies)
            $column = strtolower($code);
            if (preg_match('/^[a-z_]+$/', $column)) {
                $stat .= $column === 'game_time'
                    ? ', sum(game_length) - sum('.GameLength::offsetSql('game_type').") AS total_$code"
                    : ", sum($column) AS total_$code";
            }
        }

        $data = $this->withHeroNames(AnalyticalDb::rows(
            "SELECT hero AS hero_id, winner AS win_loss, count() AS games_played$stat FROM hp.games WHERE $where GROUP BY hero, winner"
        ))->sortBy([['name', 'asc'], ['win_loss', 'asc']])->values();

        if ($groupSize) {
            return [$data, collect(), null];
        }

        // ban_total, not bans: an alias named bans would replace the column in ARRAY JOIN
        $banSummary = $filters->summaryWhere(bans: true);
        $banData = $this->withHeroNames(AnalyticalDb::rows($banSummary !== null
            ? "SELECT hero AS hero_id, sum(bans) AS ban_total FROM hp.global_bans WHERE $banSummary GROUP BY hero"
            : 'SELECT ban.hero AS hero_id, count() * 0.1 AS ban_total FROM hp.games ARRAY JOIN bans AS ban WHERE '.$filters->where(mirror: false, bans: true).' AND ban.hero != 0 GROUP BY hero_id'
        ))->map(function ($row) {
            $row->bans = $row->ban_total;

            return $row;
        })->sortBy('name')->values();

        $phaseData = null;
        if ($banPhases) {
            $first = implode(', ', self::FIRST_BAN_SLOTS);
            $second = implode(', ', self::SECOND_BAN_SLOTS);
            // By real rank, as global_hero_draft_order_real_rank: only the banning team's ranked players, 0.2 each
            $draftSummary = $filters->summaryWhere();
            if ($draftSummary !== null) {
                $phaseData = AnalyticalDb::rows(
                    "SELECT hero AS ban_hero, sumIf(games, pick_number IN ($first)) AS early_bans, sumIf(games, pick_number IN ($second)) AS mid_bans
                     FROM hp.global_draft WHERE $draftSummary AND pick_number IN ($first, $second) GROUP BY hero"
                )->keyBy('ban_hero');
            } else {
                [$where, $share] = $filters->realTier === null
                    ? [$filters->where(mirror: false).' AND length(draft_order) = 16', 0.1]
                    : [GlobalDraftController::draftWhere($filters), 0.2];
                $phaseData = AnalyticalDb::rows(
                    "SELECT d.hero AS ban_hero, countIf(d.pick_number IN ($first)) * $share AS early_bans, countIf(d.pick_number IN ($second)) * $share AS mid_bans
                     FROM hp.games ARRAY JOIN draft_order AS d WHERE $where AND d.pick_number IN ($first, $second) GROUP BY ban_hero"
                )->keyBy('ban_hero');
            }
        }

        return [$data, $banData, $phaseData];
    }

    /** Adds name, short_name and role (heroes.new_role) by hero_id; rows for unknown heroes are dropped. */
    private function withHeroNames($rows)
    {
        $heroes = $this->globalDataService->getHeroes()->keyBy('id');

        return $rows->filter(fn ($row) => $heroes->has($row->hero_id))->map(function ($row) use ($heroes) {
            $hero = $heroes[$row->hero_id];
            $row->name = $hero->name;
            $row->short_name = $hero->short_name;
            $row->role = $hero->new_role;

            return $row;
        });
    }

    /**
     * Real Storm League ranks: Storm League only, no HP tiers, hero level, group size or win rate change.
     */
    private function executeGlobalHeroRealRankData(Request $request, $gameVersionIDs, $gameMap, $mirror, $region, array $stats, bool $statColumns, $hero, $role)
    {
        $filters = new AnalyticalDbGlobalFilters($gameVersionIDs, [5], null, null, null, $gameMap, null, $mirror, $region,
            $this->globalDataService->getRealLeagueTierFilterValues($request['sl_rank']));
        [$data, $banData, $phaseData] = $this->analyticalDbHeroData($filters, $stats, null, $request->boolean('ban_phases'));
        $changeData = $this->heroChangeData($filters, null, $this->previousGameVersionIds($request['timeframe_type'], $request['timeframe']));

        return $this->combineData($data, $stats, $statColumns, $banData, $changeData, $hero, $role, $phaseData);
    }

    /**
     * total_filter_type is the first stat's average (the API's one statfilter), 0 without one; with $statColumns
     * each stat also comes as stat_<code>, and the site's order stays by win rate.
     */
    private function combineData($data, array $stats, bool $statColumns, $banData, $changeData, $hero, $role, $phaseData = null)
    {
        $totalGamesPlayed = collect($data)->sum('games_played') / 10;

        $sortBy = $stats && ! $statColumns ? 'total_filter_type' : 'win_rate';
        $combinedData = collect($data)->groupBy('name')->map(function ($group) use ($banData, $changeData, $totalGamesPlayed, $phaseData, $stats, $statColumns) {
            $firstItem = $group->first();

            $wins = $group->where('win_loss', 1)->sum('games_played');
            $losses = $group->where('win_loss', 0)->sum('games_played');
            $gamesPlayed = $wins + $losses;

            $winRate = 0;
            if ($gamesPlayed > 0) {
                $winRate = ($wins / $gamesPlayed) * 100;
            }

            $matchingBan = $banData->where('name', $firstItem['name'])->first();
            $bans = $matchingBan ? round($matchingBan['bans']) : 0;

            $banRate = 0;
            if ($bans > 0 && $totalGamesPlayed > 0) {
                $banRate = ($bans / $totalGamesPlayed) * 100;
            }

            // Null when the previous period has no games for the hero to compare against
            $changeWinRate = $changeData?->firstWhere('name', $firstItem['name'])?->change_win_rate;

            $popularity = $totalGamesPlayed > 0 ? (($gamesPlayed + $bans) / $totalGamesPlayed) * 100 : 0;
            $pickRate = $totalGamesPlayed > 0 ? ($gamesPlayed / $totalGamesPlayed) * 100 : 0;

            $adjustedDenominator = 100 - $banRate;
            $adjustedPickRate = ($totalGamesPlayed > 0 && $adjustedDenominator > 0)
                ? (($gamesPlayed / $totalGamesPlayed) * 100) / $adjustedDenominator
                : 0;
            $influence = round((($winRate / 100) - 0.5) * ($adjustedPickRate * 10000));

            $confidenceInterval = $this->globalDataService->calculateWinRateConfidenceInterval($wins, $gamesPlayed);

            $statFilterTotal = $stats ? $group->sum('total_'.$stats[0]) : 0;
            $statAverages = [];
            foreach ($stats as $code) {
                $statAverages[$code] = $gamesPlayed > 0 ? round($group->sum('total_'.$code) / $gamesPlayed, 2) : 0;
            }

            // Only when asked for, so the usual response (and its cache) stays as it was
            // Ban Rate shared between the phases in the draft slots' proportion, so the two add up to it (a few games
            // have their bans but no draft order, so the slots alone come up slightly short)
            $phases = $phaseData === null ? [] : (function () use ($phaseData, $firstItem, $banRate) {
                $row = $phaseData->get($firstItem['hero_id']);
                $early = (float) ($row?->early_bans ?? 0);
                $mid = (float) ($row?->mid_bans ?? 0);
                $total = round($banRate, 2);
                $earlyRate = $early + $mid > 0 ? round($total * $early / ($early + $mid), 2) : 0;

                return ['early_ban_rate' => $earlyRate, 'mid_ban_rate' => $early + $mid > 0 ? round($total - $earlyRate, 2) : 0];
            })();

            return [
                'name' => $firstItem['name'],
                'short_name' => $firstItem['short_name'],
                'hero_id' => $firstItem['hero_id'],
                'role' => $firstItem['role'],
                'wins' => $wins,
                'losses' => $losses,
                'games_played' => $gamesPlayed,
                'win_rate' => round($winRate, 2),
                'ban_rate' => round($banRate, 2),
                'win_rate_change' => $changeWinRate === null ? null : round($winRate - $changeWinRate, 2),
                'popularity' => round($popularity, 2),
                'pick_rate' => round($pickRate, 2),
                'influence' => $influence,
                'confidence_interval' => round($confidenceInterval, 2),
                'total_filter_type' => $gamesPlayed > 0 ? round($statFilterTotal / $gamesPlayed, 2) : 0,
            ] + ($statColumns ? collect($statAverages)->mapWithKeys(fn ($value, $code) => ['stat_'.$code => $value])->all() : []) + $phases;
        })->sortByDesc($sortBy)->values()->toArray();

        if ($hero) {
            $combinedData = collect($combinedData)->filter(function ($item) use ($hero) {
                return $item['hero_id'] == $hero;
            })->values();
        }

        if ($role) {
            $combinedData = collect($combinedData)->filter(function ($item) use ($role) {
                return $item['role'] == $role;
            })->values();
        }

        $combinedCollection = collect($combinedData);

        $positiveInfluenceCollection = $combinedCollection->filter(function ($item) {
            return $item['influence'] > 0;
        });

        $negativeInfluenceCollection = $combinedCollection->filter(function ($item) {
            return $item['influence'] < 0;
        });

        $positiveWinRateChangeCollection = $combinedCollection->filter(function ($item) {
            return $item['win_rate_change'] > 0;
        });

        $negativeWinRateChangeCollection = $combinedCollection->filter(function ($item) {
            return $item['win_rate_change'] < 0;
        });

        $averageWinRate = $combinedCollection->avg('win_rate');
        $averageConfidenceInterval = $combinedCollection->avg('confidence_interval');
        $averagePopularity = $combinedCollection->avg('popularity');
        $averagePickRate = $combinedCollection->avg('pick_rate');
        $averageBanRate = $combinedCollection->avg('ban_rate');
        $averagePositiveInfluence = $positiveInfluenceCollection->avg('influence');
        $averageNegativeInfluence = $negativeInfluenceCollection->avg('influence');
        $averagePositiveWinRateChange = $positiveWinRateChangeCollection->avg('win_rate_change');
        $averageNegativeWinRateChange = $negativeWinRateChangeCollection->avg('win_rate_change');
        $averageGamesPlayed = count($combinedCollection) > 0 ? $combinedCollection->sum('games_played') / count($combinedCollection) : 0;
        $averageTotalFilterType = $combinedCollection->avg('total_filter_type');

        return [
            'average_win_rate' => round($averageWinRate, 2),
            'average_confidence_interval' => round($averageConfidenceInterval, 2),
            'average_popularity' => round($averagePopularity, 2),
            'average_pick_rate' => round($averagePickRate, 2),
            'average_ban_rate' => round($averageBanRate, 2),
            'average_positive_influence' => round($averagePositiveInfluence, 0),
            'average_negative_influence' => round($averageNegativeInfluence, 0),
            'average_positive_win_rate_change' => round($averagePositiveWinRateChange, 2),
            'average_negative_win_rate_change' => round($averageNegativeWinRateChange, 2),
            'average_games_played' => round($averageGamesPlayed, 0),
            'average_total_filter_type' => round($averageTotalFilterType, 0),
            'data' => $combinedData,
        ] + ($statColumns ? collect($stats)->mapWithKeys(fn ($code) => ['average_stat_'.$code => round($combinedCollection->avg('stat_'.$code), 2)])->all() : [])
          + ($phaseData === null ? [] : [
              'average_early_ban_rate' => round($combinedCollection->avg('early_ban_rate'), 2),
              'average_mid_ban_rate' => round($combinedCollection->avg('mid_ban_rate'), 2),
          ]);
    }
}
