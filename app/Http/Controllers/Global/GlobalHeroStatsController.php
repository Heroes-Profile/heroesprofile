<?php

namespace App\Http\Controllers\Global;

use App\Http\Controllers\Global\Concerns\HandlesAsyncGlobalQueries;
use App\Http\Controllers\Global\Concerns\ResolvesStatChange;
use App\Models\GlobalHeroChange;
use App\Models\GlobalHeroDraftOrder;
use App\Models\GlobalHeroDraftOrderRealRank;
use App\Models\GlobalHeroStackSize;
use App\Models\GlobalHeroStats;
use App\Models\GlobalHeroStatsBans;
use App\Models\GlobalHeroStatsBansRealRank;
use App\Models\GlobalHeroStatsRealRank;
use App\Models\SeasonGameVersion;
use App\Services\GlobalDataService;
use App\Support\ClickHouse;
use App\Support\ClickHouseGlobalFilters;
use App\Support\GameLength;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class GlobalHeroStatsController extends GlobalsInputValidationController
{
    /** Solo spans two stored values; the rest map one to one. */
    private const STACK_SIZES = [
        'Solo' => [0, 1],
        'Duo' => [2],
        '3 Players' => [3],
        '4 Players' => [4],
        '5 Players' => [5],
    ];

    use HandlesAsyncGlobalQueries;

    // reads ClickHouse when CLICKHOUSE_PAGES is on (HandlesAsyncGlobalQueries)
    public const ANALYTICALDB_PAGE = true;

    use ResolvesStatChange;

    public const MINIMUM_PATCH = '2.47.0.75589';

    // Bump when the cached data changes shape or maths, so old entries are skipped.
    private const HERO_STATS_CACHE_VERSION = 1;

    private const BAN_PHASES_CACHE_VERSION = 2;

    // Draft slots (global_hero_draft_order.pick_number) of the first and second ban phases, as the Draft page splits them
    private const FIRST_BAN_SLOTS = [0, 1, 2, 3];

    private const SECOND_BAN_SLOTS = [9, 10];

    // test site on ClickHouse: every patch can be picked (In-Game rank keeps its own floor)
    protected function minimumPatch(): string
    {
        return ClickHouse::pagesEnabled() && request('rank_source') !== 'sl' ? GlobalDataService::ALL_PATCHES : parent::minimumPatch();
    }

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
                'filters' => $this->globalDataService->getFilterData(true, ClickHouse::pagesEnabled() ? GlobalDataService::ALL_PATCHES : self::MINIMUM_PATCH),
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

        $statFilter = $request->input('statfilter');
        if (empty($statFilter)) {
            $statFilter = 'win_rate';
        }
        $hero = $this->globalDataService->getHeroFilterValue($request['hero']);
        $role = $request['role'];

        if ($request['rank_source'] === 'sl') {
            return $this->executeGlobalHeroRealRankData($request, $gameVersionIDs, $gameMap, $mirror, $region, $statFilter, $hero, $role);
        }

        $groupSize = $this->getGroupSizeFilterValues($request['groupsize']);

        if (ClickHouse::pagesEnabled()) {
            $filters = new ClickHouseGlobalFilters($gameVersionIDs, $gameType, $leagueTier, $heroLeagueTier, $roleLeagueTier, $gameMap, $heroLevel, $mirror, $region);
            $statFilter = $groupSize ? 'win_rate' : $statFilter;
            [$data, $banData, $phaseData] = $this->clickHouseHeroData($filters, $statFilter, $groupSize, $request->boolean('ban_phases'));
            $changeData = $this->heroChangeData($groupSize, $gameVersion, $region, $gameType, $gameMap, $leagueTier, $heroLeagueTier, $roleLeagueTier, $heroLevel);

            return $this->combineData($data, $statFilter, $banData, $changeData, $hero, $role, $phaseData);
        }

        if ($groupSize) {
            $statFilter = 'win_rate';

            $data = GlobalHeroStackSize::query()
                ->join('heroesprofile.heroes as heroes', 'heroes.id', '=', 'global_hero_stack_size.hero')
                ->select('heroes.name', 'heroes.short_name', 'heroes.id as hero_id', 'global_hero_stack_size.win_loss', 'heroes.new_role as role')
                ->selectRaw('SUM(global_hero_stack_size.games_played) as games_played')
                ->filterByGameVersion($gameVersionIDs)
                ->filterByGameType($gameType)
                ->filterByLeagueTier($leagueTier)
                ->filterByHeroLeagueTier($heroLeagueTier)
                ->filterByRoleLeagueTier($roleLeagueTier)
                ->filterByGameMap($gameMap)
                ->filterByHeroLevel($heroLevel)
                ->excludeMirror($mirror)
                ->filterByRegion($region)
                ->filterByHeroStackSize($groupSize)
                ->groupBy('global_hero_stack_size.hero', 'global_hero_stack_size.win_loss')
                ->orderBy('heroes.name', 'asc')
                ->orderBy('global_hero_stack_size.win_loss', 'asc')
                ->get();
        } else {
            $data = GlobalHeroStats::query()
                ->join('heroesprofile.heroes as heroes', 'heroes.id', '=', 'global_hero_stats.hero')
                ->select('heroes.name', 'heroes.short_name', 'heroes.id as hero_id', 'global_hero_stats.win_loss', 'heroes.new_role as role')
                ->selectRaw('SUM(global_hero_stats.games_played) as games_played')
                ->when(! empty($statFilter) && $statFilter !== 'win_rate', function ($query) use ($statFilter) {
                    // Game time is stored as replay length; shown as the in-game clock
                    if ($statFilter === 'game_time') {
                        return $query->selectRaw('SUM(global_hero_stats.game_time) - SUM(global_hero_stats.games_played * '.GameLength::offsetSql('global_hero_stats.game_type').') as total_filter_type');
                    }

                    return $query->selectRaw("SUM(global_hero_stats.$statFilter) as total_filter_type");
                })
                ->filterByGameVersion($gameVersionIDs)
                ->filterByGameType($gameType)
                ->filterByLeagueTier($leagueTier)
                ->filterByHeroLeagueTier($heroLeagueTier)
                ->filterByRoleLeagueTier($roleLeagueTier)
                ->filterByGameMap($gameMap)
                ->filterByHeroLevel($heroLevel)
                ->excludeMirror($mirror)
                ->filterByRegion($region)
                ->groupBy('global_hero_stats.hero', 'global_hero_stats.win_loss')
                ->orderBy('heroes.name', 'asc')
                ->orderBy('global_hero_stats.win_loss', 'asc')
                ->get();
        }

        $banData = collect();

        if (! $groupSize) {
            $banData = GlobalHeroStatsBans::query()
                ->join('heroesprofile.heroes as heroes', 'heroes.id', '=', 'global_hero_stats_bans.hero')
                ->select('heroes.name', 'heroes.id as hero_id')
                ->selectRaw('SUM(global_hero_stats_bans.bans) as bans')
                ->filterByGameVersion($gameVersionIDs)
                ->filterByGameType($gameType)
                ->filterByLeagueTier($leagueTier)
                ->filterByHeroLeagueTier($heroLeagueTier)
                ->filterByRoleLeagueTier($roleLeagueTier)
                ->filterByGameMap($gameMap)
                ->filterByHeroLevel($heroLevel)
                ->filterByRegion($region)
                ->groupBy('global_hero_stats_bans.hero')
                ->orderBy('heroes.name', 'asc')
                ->get();
        }

        // Bans by draft phase, from each hero's draft slots
        $phaseData = null;

        if (! $groupSize && $request->boolean('ban_phases')) {
            $phaseData = $this->banPhases(GlobalHeroDraftOrder::query()
                ->filterByGameVersion($gameVersionIDs)
                ->filterByGameType($gameType)
                ->filterByLeagueTier($leagueTier)
                ->filterByHeroLeagueTier($heroLeagueTier)
                ->filterByRoleLeagueTier($roleLeagueTier)
                ->filterByGameMap($gameMap)
                ->filterByHeroLevel($heroLevel)
                ->filterByRegion($region), 'global_hero_draft_order');
        }

        $changeData = $this->heroChangeData($groupSize, $gameVersion, $region, $gameType, $gameMap, $leagueTier, $heroLeagueTier, $roleLeagueTier, $heroLevel);

        return $this->combineData($data, $statFilter, $banData, $changeData, $hero, $role, $phaseData);
    }

    private function heroChangeData($groupSize, $gameVersion, $region, $gameType, $gameMap, $leagueTier, $heroLeagueTier, $roleLeagueTier, $heroLevel)
    {
        if ($groupSize || ! $this->checkIfChange($gameVersion, $region, $gameType, $gameMap, $leagueTier, $heroLeagueTier, $roleLeagueTier, $heroLevel)) {
            return null;
        }

        return GlobalHeroChange::query()
            ->join('heroesprofile.heroes', 'heroesprofile.heroes.id', '=', 'global_hero_change.hero')
            ->select('heroes.name', 'heroes.id as hero_id', 'win_rate as change_win_rate')
            ->filterByGameVersion($this->calculateGameVersionsForHeroChange($gameVersion))
            ->filterByGameType($gameType)
            ->get();
    }

    /**
     * test site: the same three result sets from hp.games. Rows carry the columns the
     * MySQL queries return, so combineData() is shared.
     */
    private function clickHouseHeroData(ClickHouseGlobalFilters $filters, string $statFilter, ?array $groupSize, bool $banPhases): array
    {
        $where = $filters->where();
        if ($groupSize) {
            $where .= ' AND stack_size IN ('.ClickHouse::ints($groupSize).')';
        }

        $stat = '';
        if ($statFilter !== 'win_rate' && preg_match('/^[a-z_]+$/', $statFilter)) {
            $stat = $statFilter === 'game_time'
                ? ', sum(game_length) - sum('.GameLength::offsetSql('game_type').') AS total_filter_type'
                : ", sum($statFilter) AS total_filter_type";
        }

        $data = $this->withHeroNames(ClickHouse::rows(
            "SELECT hero AS hero_id, winner AS win_loss, count() AS games_played$stat FROM hp.games WHERE $where GROUP BY hero, winner"
        ))->sortBy([['name', 'asc'], ['win_loss', 'asc']])->values();

        if ($groupSize) {
            return [$data, collect(), null];
        }

        // ban_total, not bans: an alias named bans would replace the column in ARRAY JOIN
        $banData = $this->withHeroNames(ClickHouse::rows(
            'SELECT ban AS hero_id, count() * 0.1 AS ban_total FROM hp.games ARRAY JOIN bans AS ban WHERE '.$filters->where(mirror: false, bans: true).' GROUP BY hero_id'
        ))->map(function ($row) {
            $row->bans = $row->ban_total;

            return $row;
        })->sortBy('name')->values();

        $phaseData = null;
        if ($banPhases) {
            $first = implode(', ', self::FIRST_BAN_SLOTS);
            $second = implode(', ', self::SECOND_BAN_SLOTS);
            $phaseData = ClickHouse::rows(
                "SELECT d.3 AS ban_hero, countIf(d.1 IN ($first)) * 0.1 AS early_bans, countIf(d.1 IN ($second)) * 0.1 AS mid_bans
                 FROM hp.games ARRAY JOIN draft_order AS d WHERE ".$filters->where(mirror: false)." AND d.1 IN ($first, $second) GROUP BY ban_hero"
            )->keyBy('ban_hero');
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
     * Each hero's bans in the first ban phase (draft slots 0-3) and the second (9-10), keyed by hero id.
     */
    private function banPhases($query, string $table)
    {
        return $query
            ->whereIn($table.'.pick_number', [...self::FIRST_BAN_SLOTS, ...self::SECOND_BAN_SLOTS])
            ->select($table.'.hero')
            ->selectRaw('SUM(CASE WHEN '.$table.'.pick_number IN ('.implode(',', self::FIRST_BAN_SLOTS).') THEN '.$table.'.count ELSE 0 END) as early_bans')
            ->selectRaw('SUM(CASE WHEN '.$table.'.pick_number IN ('.implode(',', self::SECOND_BAN_SLOTS).') THEN '.$table.'.count ELSE 0 END) as mid_bans')
            ->groupBy($table.'.hero')
            ->get()
            ->keyBy('hero');
    }

    /**
     * Real Storm League ranks: Storm League only, no HP tiers, hero level, group size or win rate change.
     */
    private function executeGlobalHeroRealRankData(Request $request, $gameVersionIDs, $gameMap, $mirror, $region, $statFilter, $hero, $role)
    {
        $realLeagueTier = $this->globalDataService->getRealLeagueTierFilterValues($request['sl_rank']);

        $data = GlobalHeroStatsRealRank::query()
            ->join('heroesprofile.heroes as heroes', 'heroes.id', '=', 'global_hero_stats_real_rank.hero')
            ->select('heroes.name', 'heroes.short_name', 'heroes.id as hero_id', 'global_hero_stats_real_rank.win_loss', 'heroes.new_role as role')
            ->selectRaw('SUM(global_hero_stats_real_rank.games_played) as games_played')
            ->when(! empty($statFilter) && $statFilter !== 'win_rate', function ($query) use ($statFilter) {
                if ($statFilter === 'game_time') {
                    return $query->selectRaw('SUM(global_hero_stats_real_rank.game_time) - SUM(global_hero_stats_real_rank.games_played * '.GameLength::OFFSET.') as total_filter_type');
                }

                return $query->selectRaw("SUM(global_hero_stats_real_rank.$statFilter) as total_filter_type");
            })
            ->filterByGameVersion($gameVersionIDs)
            ->filterByRealLeagueTier($realLeagueTier)
            ->filterByGameMap($gameMap)
            ->excludeMirror($mirror)
            ->filterByRegion($region)
            ->groupBy('global_hero_stats_real_rank.hero', 'global_hero_stats_real_rank.win_loss')
            ->orderBy('heroes.name', 'asc')
            ->orderBy('global_hero_stats_real_rank.win_loss', 'asc')
            ->get();

        $banData = GlobalHeroStatsBansRealRank::query()
            ->join('heroesprofile.heroes as heroes', 'heroes.id', '=', 'global_hero_stats_bans_real_rank.hero')
            ->select('heroes.name', 'heroes.id as hero_id')
            ->selectRaw('SUM(global_hero_stats_bans_real_rank.bans) as bans')
            ->filterByGameVersion($gameVersionIDs)
            ->filterByRealLeagueTier($realLeagueTier)
            ->filterByGameMap($gameMap)
            ->filterByRegion($region)
            ->groupBy('global_hero_stats_bans_real_rank.hero')
            ->orderBy('heroes.name', 'asc')
            ->get();

        $phaseData = $request->boolean('ban_phases') ? $this->banPhases(GlobalHeroDraftOrderRealRank::query()
            ->filterByGameVersion($gameVersionIDs)
            ->filterByRealLeagueTier($realLeagueTier)
            ->filterByGameMap($gameMap)
            ->filterByRegion($region), 'global_hero_draft_order_real_rank') : null;

        return $this->combineData($data, $statFilter, $banData, null, $hero, $role, $phaseData);
    }

    /**
     * Stack sizes for one or more selected group sizes, or null for none.
     *
     * Null is not just "do not filter" — it sends the caller to global_hero_stats
     * instead of global_hero_stack_size, which is the only table carrying ban and
     * change data. `All`, or every size picked, therefore means the same as
     * selecting nothing.
     */
    private function getGroupSizeFilterValues($groupsize)
    {
        $selected = array_filter((array) $groupsize, fn ($value) => $value !== null && $value !== '');

        if ($selected === [] || in_array('All', $selected, true)) {
            return null;
        }

        if (array_diff(array_keys(self::STACK_SIZES), $selected) === []) {
            return null;
        }

        $values = [];

        foreach ($selected as $entry) {
            $values = array_merge($values, self::STACK_SIZES[$entry] ?? []);
        }

        return $values === [] ? null : array_values(array_unique($values));
    }

    private function combineData($data, $statFilter, $banData, $changeData, $hero, $role, $phaseData = null)
    {
        $totalGamesPlayed = collect($data)->sum('games_played') / 10;

        $sortBy = $statFilter == 'win_rate' ? 'win_rate' : 'total_filter_type';
        $combinedData = collect($data)->groupBy('name')->map(function ($group) use ($banData, $changeData, $totalGamesPlayed, $phaseData) {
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

            $changeWinRate = 0;

            if ($changeData) {
                $matchingChange = $changeData->where('name', $firstItem['name'])->first();
                if ($matchingChange) {
                    $changeWinRate = $matchingChange['change_win_rate'];
                }
            }

            $popularity = $totalGamesPlayed > 0 ? (($gamesPlayed + $bans) / $totalGamesPlayed) * 100 : 0;
            $pickRate = $totalGamesPlayed > 0 ? ($gamesPlayed / $totalGamesPlayed) * 100 : 0;

            $adjustedDenominator = 100 - $banRate;
            $adjustedPickRate = ($totalGamesPlayed > 0 && $adjustedDenominator > 0)
                ? (($gamesPlayed / $totalGamesPlayed) * 100) / $adjustedDenominator
                : 0;
            $influence = round((($winRate / 100) - 0.5) * ($adjustedPickRate * 10000));

            $confidenceInterval = $this->globalDataService->calculateWinRateConfidenceInterval($wins, $gamesPlayed);

            $statFilterTotal = $group->sum('total_filter_type');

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
                'win_rate_change' => round($winRate - $changeWinRate, 2),
                'popularity' => round($popularity, 2),
                'pick_rate' => round($pickRate, 2),
                'influence' => $influence,
                'confidence_interval' => round($confidenceInterval, 2),
                'total_filter_type' => $gamesPlayed > 0 ? round($statFilterTotal / $gamesPlayed, 2) : 0,
            ] + $phases;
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
        ] + ($phaseData === null ? [] : [
            'average_early_ban_rate' => round($combinedCollection->avg('early_ban_rate'), 2),
            'average_mid_ban_rate' => round($combinedCollection->avg('mid_ban_rate'), 2),
        ]);
    }
}
