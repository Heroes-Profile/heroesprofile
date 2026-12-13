<?php

namespace App\Http\Controllers\Global;

use App\Http\Controllers\Global\Concerns\HandlesAsyncGlobalQueries;
use App\Http\Controllers\Global\Concerns\ResolvesStatChange;
use App\Models\GameType;
use App\Models\GlobalHeroTalentDetails;
use App\Models\GlobalHeroTalentDetailsRealRank;
use App\Models\GlobalHeroTalentsRealRank;
use App\Models\HeroesDataTalent;
use App\Models\SeasonGameVersion;
use App\Rules\HeroInputValidation;
use App\Rules\StatFilterInputValidation;
use App\Rules\TalentBuildTypeInputValidation;
use App\Services\LocalizedGameStrings;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbGlobalFilters;
use App\Support\BuildWinChance;
use App\Support\DataSourceDebug;
use App\Support\GameLength;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Validator;

class GlobalTalentStatsController extends GlobalsInputValidationController
{
    use HandlesAsyncGlobalQueries;
    use ResolvesStatChange;

    // reads analyticaldb, uncached (HandlesAsyncGlobalQueries); SL rank source stays on the MySQL real-rank tables
    public const ANALYTICALDB_PAGE = true;

    private const TALENT_LEVELS = [
        1 => 'level_one',
        4 => 'level_four',
        7 => 'level_seven',
        10 => 'level_ten',
        13 => 'level_thirteen',
        16 => 'level_sixteen',
        20 => 'level_twenty',
    ];

    public const MINIMUM_PATCH = '2.50.0.79155';

    // Bump when the cached data changes shape or maths, so old entries are skipped.
    private const TALENT_STATS_CACHE_VERSION = 2;

    private const BUILDS_CACHE_VERSION = 2;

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

        $defaultTimeframeType = $this->globalDataService->getDefaultTimeframeType();
        $defaultTimeframe = $this->globalDataService->getDefaultTimeframe();
        $gameTypeDefault = $this->globalDataService->getGameTypeDefault('multi');
        $defaultBuildType = $this->globalDataService->getDefaultBuildType();

        $initialTalentData = null;
        $initialBuildData = null;
        $majorBuildData = null;
        $heroGames = 0;
        $majorPatch = implode('.', array_slice(explode('.', $defaultTimeframe), 0, 2));

        // Default view only: anything in the query string means the page asks for something else.
        if ($userinput && empty($request->query())) {
            $parameters = [
                'hero' => $userinput->name,
                'timeframe_type' => $defaultTimeframeType,
                'timeframe' => [$defaultTimeframe],
                'game_type' => $gameTypeDefault,
                'statfilter' => 'win_rate',
                'mirror' => '0',
            ];
            $buildParameters = array_merge($parameters, ['talentbuildtype' => $defaultBuildType]);

            $initialTalentData = $this->executeGlobalHeroTalentData(new Request($parameters));
            $initialBuildData = $this->executeGlobalHeroTalentBuildData(new Request($buildParameters));

            // Search snippet's numbers come from the whole major patch, not the newest build
            $major = ['timeframe_type' => 'major', 'timeframe' => [$majorPatch]];
            $majorTalentData = $this->executeGlobalHeroTalentData(new Request(array_merge($parameters, $major)));
            $majorBuildData = $this->executeGlobalHeroTalentBuildData(new Request(array_merge($buildParameters, $major)));
            // Every game picks a level 1 talent
            $heroGames = $majorTalentData ? (int) collect(data_get($majorTalentData, 1))->sum('games_played') : 0;

            // Embedded in the page, so they miss the API's LocalizeGameStrings middleware
            $locale = App::getLocale();
            if ($locale !== 'en') {
                $localize = function ($data) use ($locale) {
                    $array = json_decode(json_encode($data), true);

                    return is_array($array) ? app(LocalizedGameStrings::class)->localizeTalents($array, $locale) : $data;
                };
                $initialTalentData = $initialTalentData === null ? null : $localize($initialTalentData);
                $initialBuildData = $initialBuildData === null ? null : $localize($initialBuildData);
            }
        }

        return view('Global.Talents.globalTalentStats')
            ->with([
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
                'heroes' => $this->globalDataService->getHeroes(),
                'userinput' => $userinput,
                'filters' => $this->globalDataService->getFilterData(true, self::MINIMUM_PATCH),
                'gametypedefault' => $gameTypeDefault,
                'defaulttimeframetype' => $defaultTimeframeType,
                'advancedfiltering' => $this->globalDataService->getAdvancedFilterShowDefault(),
                'defaulttimeframe' => [$defaultTimeframe],
                'defaultbuildtype' => $defaultBuildType,
                'talentStatsLayout' => $this->globalDataService->getTalentStatsLayout(),
                'talentstatsstyle' => $this->globalDataService->getTalentStatsStyle(),
                'talentimages' => $this->globalDataService->getPreloadTalentImageUrls(),
                'urlparameters' => $request->all(),
                'initialtalentdata' => $initialTalentData,
                'initialbuilddata' => $initialBuildData,
                'topbuild' => $majorBuildData ? collect($majorBuildData)->first() : null,
                'majorpatch' => $majorPatch,
                'herogames' => $heroGames,
            ]);
    }

    public function getGlobalHeroTalentData(Request $request)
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

        $cacheKey = $this->globalCacheKey('GlobalHeroTalentStats', SeasonGameVersion::select('id')->whereIn('game_version', $gameVersion)->pluck('id')->toArray(), $request->all(), self::TALENT_STATS_CACHE_VERSION);

        return $this->asyncGlobalResponse($request, $cacheKey, $gameVersion, 'executeGlobalHeroTalentData');
    }

    public function executeGlobalHeroTalentData(Request $request)
    {
        $hero = $this->globalDataService->getHeroFilterValue($request['hero']);

        $gameVersion = $this->globalDataService->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']);

        $gameType = $this->globalDataService->getGameTypeFilterValues($request['game_type']);
        $leagueTier = $request['league_tier'];
        $heroLeagueTier = $request['hero_league_tier'];
        $roleLeagueTier = $request['role_league_tier'];
        $gameMap = $this->globalDataService->getGameMapFilterValues($request['game_map']);
        $heroLevel = $request['hero_level'];
        $region = $this->globalDataService->getRegionFilterValues($request['region']);
        $statFilter = $this->normalizeStatFilter($request['statfilter'] ?? null);
        $mirror = $request['mirror'];
        $realLeagueTier = $this->realLeagueTierFor($request);
        $model = is_null($realLeagueTier) ? GlobalHeroTalentDetails::class : GlobalHeroTalentDetailsRealRank::class;
        $table = (new $model)->getTable();

        $gameVersionIds = SeasonGameVersion::whereIn('game_version', $gameVersion)
            ->pluck('id')
            ->toArray();

        if (empty($gameVersionIds)) {
            return collect();
        }

        $data = is_null($realLeagueTier) ? $this->analyticalDbTalentDetails(
            new AnalyticalDbGlobalFilters($gameVersionIds, $gameType, $leagueTier, $heroLeagueTier, $roleLeagueTier, $gameMap, $heroLevel, $mirror, $region),
            $hero,
            $statFilter
        ) : $model::query()
            ->join('heroesprofile.heroes as heroes', 'heroes.id', '=', "{$table}.hero")
            ->select('heroes.name', "{$table}.hero as id", "{$table}.win_loss", "{$table}.talent", "{$table}.level")
            ->selectRaw("SUM({$table}.games_played) as games_played")
            ->when($statFilter !== 'win_rate', function ($query) use ($statFilter, $table, $realLeagueTier) {
                if ($statFilter === 'game_time') {
                    return $query->selectRaw("SUM({$table}.game_time) - SUM({$table}.games_played * ".$this->gameTimeOffsetSql($table, $realLeagueTier).') as total_filter_type');
                }

                $column = str_replace('`', '``', $statFilter);

                return $query->selectRaw("SUM(`{$table}`.`{$column}`) as total_filter_type");
            })
            ->filterByGameVersion($gameVersionIds)
            ->filterByHero($hero)
            ->tap(fn ($query) => $this->applyRankFilters($query, $realLeagueTier, $gameType, $leagueTier, $heroLeagueTier, $roleLeagueTier, $heroLevel))
            ->filterByGameMap($gameMap)
            ->excludeMirror($mirror)
            ->filterByRegion($region)
            ->groupBy("{$table}.hero", "{$table}.win_loss", "{$table}.talent", "{$table}.level")
            ->with(['talentInfo' => function ($query) {
                $query->withAllStatuses();
            }])
            ->get()
            ->map(function ($item) {
                $array = $item->toArray();
                // Normalize talentInfo to camelCase (toArray() converts relations to snake_case)
                if (isset($array['talent_info']) && ! isset($array['talentInfo'])) {
                    $array['talentInfo'] = $array['talent_info'];
                    unset($array['talent_info']);
                }

                return $array;
            });

        // Each talent's win rate over the previous period, with the same filters, keyed level|talent
        $changeData = null;
        $previousIds = $this->previousGameVersionIds($request['timeframe_type'], $request['timeframe']);
        if ($previousIds !== null && is_null($realLeagueTier)) {
            $tiers = implode(', ', array_map(fn ($level, $col) => "($level, ifNull($col, 0))", array_keys(self::TALENT_LEVELS), self::TALENT_LEVELS));
            $changeData = AnalyticalDb::rows(
                'SELECT t.1 AS talent_level, t.2 AS talent, countIf(winner = 1) / count() * 100 AS win_rate
                 FROM hp.games ARRAY JOIN ['.$tiers.'] AS t
                 WHERE '.(new AnalyticalDbGlobalFilters($previousIds, $gameType, $leagueTier, $heroLeagueTier, $roleLeagueTier, $gameMap, $heroLevel, $mirror, $region))->where()
                    .' AND hero = '.AnalyticalDb::ints($hero).' AND t.2 != 0 GROUP BY talent_level, talent'
            )->keyBy(fn ($row) => $row->talent_level.'|'.$row->talent);
        } elseif ($previousIds !== null) {
            $changeData = $model::query()
                ->select("{$table}.level", "{$table}.talent")
                ->selectRaw("SUM(CASE WHEN {$table}.win_loss = 1 THEN {$table}.games_played ELSE 0 END) / SUM({$table}.games_played) * 100 as win_rate")
                ->filterByGameVersion($previousIds)
                ->filterByHero($hero)
                ->tap(fn ($query) => $this->applyRankFilters($query, $realLeagueTier, $gameType, $leagueTier, $heroLeagueTier, $roleLeagueTier, $heroLevel))
                ->filterByGameMap($gameMap)
                ->excludeMirror($mirror)
                ->filterByRegion($region)
                ->groupBy("{$table}.level", "{$table}.talent")
                ->get()
                ->keyBy(fn ($row) => $row->level.'|'.$row->talent);
        }

        $data = collect($data)->groupBy('level')->map(function ($levelGroup) use ($changeData) {

            // Exclude talent 0 when calculating total games at this level
            $validTalents = $levelGroup->groupBy('talent')->filter(function ($talentGroup) {
                $firstItem = $talentGroup->first();

                return $firstItem['talent'] != 0;
            });

            // Calculate total games at this level by summing wins + losses for each valid talent (excluding talent 0)
            $totalGamesPlayed = $validTalents->map(function ($talentGroup) {
                $wins = $talentGroup->where('win_loss', 1)->sum('games_played');
                $losses = $talentGroup->where('win_loss', 0)->sum('games_played');

                return $wins + $losses;
            })->sum();

            return $levelGroup->groupBy('talent')->map(function ($talentGroup) use ($totalGamesPlayed, $changeData) {
                $firstItem = $talentGroup->first();

                $wins = $talentGroup->where('win_loss', 1)->sum('games_played');
                $losses = $talentGroup->where('win_loss', 0)->sum('games_played');
                $gamesPlayed = $wins + $losses;
                // Handle both camelCase and snake_case for talentInfo
                $talentInfo = $firstItem['talentInfo'] ?? $firstItem['talent_info'] ?? null;

                $winRate = $gamesPlayed > 0 ? round(($wins / $gamesPlayed) * 100, 2) : 0;
                $popularity = $totalGamesPlayed > 0 ? round(($gamesPlayed / $totalGamesPlayed) * 100, 2) : 0;

                $statFilterTotal = $talentGroup->sum('total_filter_type');

                $change = $changeData ? $changeData->get($firstItem['level'].'|'.$firstItem['talent']) : null;

                if ($talentInfo && isset($talentInfo['hero_name']) && $talentInfo['hero_name'] == $firstItem['name']) {
                    return [
                        'name' => $firstItem['name'],
                        'hero_id' => $firstItem['id'],
                        'wins' => $wins,
                        'losses' => $losses,
                        'games_played' => $gamesPlayed,
                        'popularity' => $popularity,
                        'win_rate' => $winRate,
                        'win_rate_change' => $change ? round($winRate - $change->win_rate, 2) : null,
                        'level' => $firstItem['level'],
                        'sort' => isset($talentInfo['sort']) ? $talentInfo['sort'] : null,
                        'talentInfo' => $talentInfo,
                        'total_filter_type' => $gamesPlayed > 0 ? round($statFilterTotal / $gamesPlayed, 2) : 0,
                    ];
                }

            })->sortBy('sort')->filter()->values()->toArray();
        });

        return $data;
    }

    /**
     * global_hero_talents_details from hp.games: one row per player per talent tier, no-talent tiers left out
     * (the model's excludeNoTalent scope). Rows carry the columns the real-rank query returns.
     */
    private function analyticalDbTalentDetails(AnalyticalDbGlobalFilters $filters, $hero, string $statFilter)
    {
        $tiers = implode(', ', array_map(fn ($level, $col) => "($level, ifNull($col, 0))", array_keys(self::TALENT_LEVELS), self::TALENT_LEVELS));
        $stat = $statFilter === 'win_rate' ? '' : ', '.$this->analyticalDbStatSql($statFilter).' AS total_filter_type';

        // talent_level, not level: level is a scores column
        $rows = AnalyticalDb::rows(
            "SELECT winner AS win_loss, t.1 AS talent_level, t.2 AS talent, count() AS games_played$stat
             FROM hp.games ARRAY JOIN [$tiers] AS t
             WHERE ".$filters->where().' AND hero = '.AnalyticalDb::ints($hero).' AND t.2 != 0
             GROUP BY win_loss, talent_level, talent ORDER BY talent_level, talent, win_loss'
        );

        $heroName = $this->globalDataService->getHeroes()->firstWhere('id', $hero)?->name;
        $talents = HeroesDataTalent::withAllStatuses()->whereIn('talent_id', $rows->pluck('talent')->unique()->values())->get()->keyBy('talent_id');

        return $rows->map(fn ($row) => [
            'name' => $heroName,
            'id' => (int) $hero,
            'win_loss' => $row->win_loss,
            'talent' => $row->talent,
            'level' => $row->talent_level,
            'games_played' => $row->games_played,
        ] + ($statFilter === 'win_rate' ? [] : ['total_filter_type' => $row->total_filter_type]) + [
            'talentInfo' => $talents->get($row->talent)?->toArray(),
        ]);
    }

    /** The calculator's stat sums: NULL scores counted as 0, game time less the pre-game period */
    private function analyticalDbStatSql(string $statFilter): string
    {
        if ($statFilter === 'game_time') {
            return 'sum(game_length) - sum('.GameLength::offsetSql('game_type').')';
        }

        // ClickHouse names are case sensitive (protection_Allies)
        $column = strtolower($statFilter);

        return preg_match('/^[a-z_]+$/', $column) ? "sum(ifNull($column, 0))" : '0';
    }

    public function getGlobalHeroTalentBuildData(Request $request)
    {

        // return response()->json($request->all());

        $validationRules = array_merge($this->globalsValidationRules($request['timeframe_type'], $request['timeframe']), [
            'hero' => ['required', new HeroInputValidation],
            'talentbuildtype' => ['required', new TalentBuildTypeInputValidation],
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

        $cacheKey = $this->globalCacheKey('GlobalHeroTalentStatsBuilds', SeasonGameVersion::select('id')->whereIn('game_version', $gameVersion)->pluck('id')->toArray(), $request->all(), self::BUILDS_CACHE_VERSION);

        return $this->asyncGlobalResponse($request, $cacheKey, $gameVersion, 'executeGlobalHeroTalentBuildData');
    }

    /**
     * The site's top build for every hero in QM, SL and ARAM under the default view, answered from analyticaldb in
     * one batch: the same build each hero's own builds request puts first.
     */
    public function getGlobalHeroTalentBuildDataAll(Request $request)
    {
        $gameTypes = ['qm', 'sl', 'ar'];
        $parameters = [
            'talentbuildtype' => $this->globalDataService->getDefaultBuildType(),
            'timeframe_type' => $this->globalDataService->getDefaultTimeframeType(),
            'timeframe' => [$this->globalDataService->getDefaultTimeframe()],
            'game_type' => $gameTypes,
            'statfilter' => 'win_rate',
            'mirror' => '0',
        ];

        $heroes = $this->globalDataService->getHeroes();
        $gameTypeIds = GameType::whereIn('short_name', $gameTypes)->pluck('type_id', 'short_name');
        $this->buildsToReturn = self::DEFAULT_BUILDS_TO_RETURN;
        $builds = $this->analyticalDbBuilds(new Request($parameters), $heroes, true);

        $result = [];
        foreach ($heroes as $heroModel) {
            foreach ($gameTypes as $gameType) {
                $result[$heroModel->name][$gameType] = collect($builds[$gameTypeIds[$gameType].'|'.$heroModel->id] ?? [])->take(1)->values();
            }
        }

        return $result;
    }

    /**
     * Every hero's builds under one set of filters, for the public API: one entry per hero, game types counted
     * together rather than grouped, each the same answer the single-hero builds request gives.
     */
    public function getGlobalHeroTalentBuildDataAllFiltered(Request $request)
    {
        $validationRules = array_merge($this->globalsValidationRules($request['timeframe_type'], $request['timeframe']), [
            'talentbuildtype' => ['required', new TalentBuildTypeInputValidation],
        ]);

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $heroes = $this->globalDataService->getHeroes();
        $this->buildsToReturn = $this->buildsToReturnFor($request);
        $builds = $this->analyticalDbBuilds($request, $heroes, false);

        $result = [];
        foreach ($heroes as $heroModel) {
            $result[$heroModel->name] = $builds[$heroModel->id] ?? collect();
        }

        return response()->json($result)
            ->header('X-Global-Async-Mode', 'analyticaldb')
            ->withHeaders(DataSourceDebug::allowed() ? ['X-Global-Data-Source' => AnalyticalDb::sourceLabel()] : []);
    }

    /**
     * How many builds one request asked for. The site's pages send nothing and get
     * the default; `total_builds` is the public API's way of asking for another
     * number, as the old API's parameter of the same name was.
     */
    private function buildsToReturnFor(Request $request): int
    {
        $requested = $request['total_builds'] ?? null;

        if ($requested === null || $requested === '') {
            return self::DEFAULT_BUILDS_TO_RETURN;
        }

        return max(1, min((int) $requested, self::MAX_BUILDS_TO_RETURN));
    }

    public function executeGlobalHeroTalentBuildData(Request $request)
    {
        $heroModel = $this->globalDataService->getHeroModel($request['hero']);

        // Read off the request, not held on the controller: this runs inside a job
        // that resolves its own instance, so anything set before the job was
        // created is gone by the time the query gets here.
        $this->buildsToReturn = $this->buildsToReturnFor($request);

        $realLeagueTier = $this->realLeagueTierFor($request);
        if (is_null($realLeagueTier)) {
            return $this->analyticalDbBuilds($request, collect([$heroModel]), false)[$heroModel->id] ?? collect();
        }

        $statFilter = $this->normalizeStatFilter($request['statfilter'] ?? null);
        $topBuilds = $this->selectBuilds($this->realRankFullBuilds($request, $heroModel->id, $realLeagueTier), $request['talentbuildtype']);
        $buildData = $this->realRankBuildPaths($request, $heroModel->id, $realLeagueTier, $topBuilds, $statFilter);

        return $this->presentBuilds($topBuilds, $buildData, $heroModel, $this->heroTalents(collect([$heroModel]))->get($heroModel->name, collect()), $statFilter);
    }

    /** The build type's pick from a hero's full builds: most played, then one per level 1-7 path (HP Algorithm) or per talent at one tier (Unique). */
    private function selectBuilds($fullBuilds, $talentbuildType)
    {
        $fullBuilds = $fullBuilds->sortByDesc('games_played');

        if ($talentbuildType == 'Popular') {
            return $fullBuilds->take($this->buildsToReturn);
        }

        if ($talentbuildType == 'HP Algorithm') {
            return $fullBuilds->unique(fn ($row) => $row->level_one.'-'.$row->level_four.'-'.$row->level_seven)->take($this->buildsToReturn);
        }

        $column = $this->uniqueBuildColumn($talentbuildType);

        return $column ? $fullBuilds->unique($column)->take($this->buildsToReturn) : collect();
    }

    /** The tier a "Unique Lvl N" build type keeps one build per talent of, or null for the other types. */
    private function uniqueBuildColumn($talentbuildType): ?string
    {
        if (! is_string($talentbuildType) || strpos($talentbuildType, 'Unique') === false || ! preg_match('/\d+/', $talentbuildType, $matches)) {
            return null;
        }

        return self::TALENT_LEVELS[(int) $matches[0]] ?? null;
    }

    /** Win rates, talents and the hero on each picked build, best first. */
    private function presentBuilds($topBuilds, array $allBuildData, $heroModel, $talentData, string $statFilter)
    {
        // Map the data back to each build
        foreach ($topBuilds as $build) {
            $buildKey = $build->level_one.'-'.$build->level_four.'-'.$build->level_seven.'-'.
                        $build->level_ten.'-'.$build->level_thirteen.'-'.$build->level_sixteen.'-'.
                        $build->level_twenty;
            $build->buildData = $allBuildData[$buildKey] ?? [
                'wins' => 0,
                'losses' => 0,
                'total_filter_type' => 0,
            ];
        }

        $sortBy = $statFilter == 'win_rate' ? 'win_rate' : 'total_filter_type';

        $topBuilds->transform(function ($item) use ($talentData, $heroModel) {
            $buildData = $item->buildData ?? ['wins' => 0, 'losses' => 0, 'total_filter_type' => 0];

            $wins = $buildData['wins'] ?? 0;
            $losses = $buildData['losses'] ?? 0;
            $gamesPlayed = $wins + $losses;
            $winRate = $gamesPlayed > 0 ? $wins / $gamesPlayed : 0;

            $item->games_played = (int) round($gamesPlayed);
            $item->win_rate = round($winRate * 100, 2);
            // Hero Stats' ± on the effective game count: games that ended before level 20 count for less
            $weightSquared = $buildData['weight_squared'] ?? 0;
            $effectiveGames = $weightSquared > 0 ? $gamesPlayed * $gamesPlayed / $weightSquared : 0;
            $item->confidence_interval = round($this->globalDataService->calculateWinRateConfidenceInterval($winRate * $effectiveGames, $effectiveGames), 2);
            $item->hero = $heroModel;
            foreach (self::TALENT_LEVELS as $column) {
                $item->{$column} = $talentData[$item->{$column}] ?? null;
            }
            $item->total_filter_type = ($gamesPlayed > 0 ? round(($buildData['total_filter_type'] ?? 0) / $gamesPlayed, 2) : 0);

            return $item;
        });

        return $topBuilds->sortByDesc($sortBy)->values();
    }

    /** Each hero's talents keyed by talent_id, by hero name. */
    private function heroTalents($heroes)
    {
        return HeroesDataTalent::withAllStatuses()
            ->whereIn('hero_name', $heroes->pluck('name')->all())
            ->get()
            ->groupBy('hero_name')
            ->map(fn ($talents) => $talents->keyBy('talent_id'));
    }

    /** A builds request's filters as the global_hero_talents columns. */
    private function buildFilters(Request $request): array
    {
        return [
            'gameVersionIDs' => SeasonGameVersion::whereIn('game_version', $this->globalDataService->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']))->pluck('id')->toArray(),
            'gameType' => GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->toArray(),
            'leagueTier' => $request['league_tier'],
            'heroLeagueTier' => $request['hero_league_tier'],
            'roleLeagueTier' => $request['role_league_tier'],
            'gameMap' => $this->globalDataService->getGameMapFilterValues($request['game_map']),
            'heroLevel' => $request['hero_level'],
            'mirror' => $request['mirror'],
            'region' => $this->globalDataService->getRegionFilterValues($request['region']),
        ];
    }

    /**
     * Builds for several heroes at once from hp.games, keyed by hero id, or "game_type|hero id" with $byGameType.
     * Each key gets what the single-hero request returns: the same picks, win chance weighting and shape.
     */
    private function analyticalDbBuilds(Request $request, $heroes, bool $byGameType): array
    {
        $statFilter = $this->normalizeStatFilter($request['statfilter'] ?? null);
        $talentbuildType = $request['talentbuildtype'];
        $filters = new AnalyticalDbGlobalFilters(...$this->buildFilters($request));
        $keys = $byGameType ? ['game_type', 'hero'] : ['hero'];
        $key = fn ($row) => implode('|', array_map(fn ($column) => $row->{$column}, $keys));

        if ($talentbuildType == 'Popular') {
            $distinct = [];
        } elseif ($talentbuildType == 'HP Algorithm') {
            $distinct = ['level_one', 'level_four', 'level_seven'];
        } elseif ($column = $this->uniqueBuildColumn($talentbuildType)) {
            $distinct = [$column];
        } else {
            return [];
        }

        // The build objects carry only what the single-hero rows did; the group key holds the game type
        $levels = ['hero', ...self::TALENT_LEVELS, 'games_played'];
        $topBuilds = $this->analyticalDbFullBuilds($filters, $heroes->pluck('id')->all(), $keys, $distinct)
            ->groupBy(fn ($row) => implode('|', array_map(fn ($column) => $row[$column], $keys)))
            ->map(fn ($rows) => $this->selectBuilds($rows->map(fn ($row) => (object) array_intersect_key($row, array_flip($levels))), $talentbuildType));

        $paths = $this->analyticalDbBuildPaths($filters, $topBuilds, $keys, $statFilter)->groupBy($key);
        $heroModels = $heroes->keyBy('id');
        $talents = $this->heroTalents($heroes);

        return $topBuilds->map(function ($builds, $group) use ($paths, $heroModels, $talents, $statFilter) {
            $heroModel = $heroModels[$builds->first()->hero];
            $buildData = BuildWinChance::compute($builds, $paths->get($group, collect()), $statFilter !== 'win_rate');

            return $this->presentBuilds($builds, $buildData, $heroModel, $talents->get($heroModel->name, collect()), $statFilter);
        })->all();
    }

    /**
     * The heroes' full builds (a talent at every tier) with their games, most played first, as the calculator's
     * talent_combinations rows with level_twenty != 0, per $keys group. $distinct: keep only the most played build
     * per value of these columns. Cut to buildsToReturn per group here so a whole patch's builds don't come back.
     */
    private function analyticalDbFullBuilds(AnalyticalDbGlobalFilters $filters, array $heroIds, array $keys, array $distinct)
    {
        $levels = implode(', ', self::TALENT_LEVELS);
        $groups = implode(', ', $keys);
        $full = implode(' AND ', array_map(fn ($col) => "$col != 0", self::TALENT_LEVELS));
        $limitBy = $distinct === [] ? '' : "LIMIT 1 BY $groups, ".implode(', ', $distinct);

        return AnalyticalDb::rows(
            "SELECT $groups, $levels, games_played FROM (
                SELECT $groups, $levels, count() AS games_played FROM hp.games
                WHERE ".$filters->where().' AND hero IN ('.AnalyticalDb::ints($heroIds ?: [-1]).") AND $full
                GROUP BY $groups, $levels ORDER BY games_played DESC, $levels $limitBy
             ) ORDER BY games_played DESC, $levels LIMIT ".(int) $this->buildsToReturn." BY $groups"
        )->map(fn ($row) => array_map('intval', $row->toArray()));
    }

    /**
     * Every game on the builds' level 1-10 paths, by result and later talents, per $keys group. The calculator cut
     * a player's talents at the first tier with none, so a tier after an empty one counts as 0.
     */
    private function analyticalDbBuildPaths(AnalyticalDbGlobalFilters $filters, $topBuilds, array $keys, string $statFilter)
    {
        $builds = $topBuilds->flatMap(fn ($builds, $group) => $builds->map(fn ($build) => [...explode('|', (string) $group), $build->level_one, $build->level_four, $build->level_seven, $build->level_ten]));
        if ($builds->isEmpty()) {
            return collect();
        }

        $groups = implode(', ', $keys);
        $pathColumns = [...$keys, 'level_one', 'level_four', 'level_seven', 'level_ten'];
        $paths = $builds->map(fn ($path) => '('.AnalyticalDb::ints($path).')')->unique()->implode(', ');
        $heroes = AnalyticalDb::ints($topBuilds->map(fn ($builds) => $builds->first()->hero)->unique()->values()->all());
        $stat = $statFilter === 'win_rate' ? '' : ', '.$this->analyticalDbStatSql($statFilter).' AS total_filter_type';

        // t13/t16/t20, not the column names: the column would be read in GROUP BY instead of the alias
        return AnalyticalDb::rows(
            "SELECT $groups, winner AS win_loss, level_one, level_four, level_seven, level_ten,
                ifNull(level_thirteen, 0) AS t13, if(t13 = 0, 0, ifNull(level_sixteen, 0)) AS t16, if(t16 = 0, 0, ifNull(level_twenty, 0)) AS t20,
                count() AS games_played$stat
             FROM hp.games
             WHERE ".$filters->where()." AND hero IN ($heroes) AND (".implode(', ', $pathColumns).") IN ($paths)
             GROUP BY $groups, win_loss, level_one, level_four, level_seven, level_ten, t13, t16, t20
             ORDER BY $groups, win_loss, level_one, level_four, level_seven, level_ten, t13, t16, t20"
        )->map(fn ($row) => (object) (array_intersect_key($row->toArray(), array_flip($keys)) + [
            'win_loss' => $row->win_loss,
            'level_one' => $row->level_one,
            'level_four' => $row->level_four,
            'level_seven' => $row->level_seven,
            'level_ten' => $row->level_ten,
            'level_thirteen' => $row->t13,
            'level_sixteen' => $row->t16,
            'level_twenty' => $row->t20,
            'games_played' => $row->games_played,
            'total_filter_type' => $row->total_filter_type ?? null,
        ]));
    }

    /** The SL rank source's full builds, from global_hero_talents_real_rank. */
    private function realRankFullBuilds(Request $request, $hero, array $realLeagueTier)
    {
        $f = $this->buildFilters($request);
        $table = (new GlobalHeroTalentsRealRank)->getTable();

        return GlobalHeroTalentsRealRank::query()
            ->join('heroesprofile_globals.talent_combinations as talent_combinations', 'talent_combinations.talent_combination_id', '=', "{$table}.talent_combination_id")
            ->select("{$table}.hero", 'level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty')
            ->selectRaw("SUM({$table}.games_played) AS games_played")
            ->filterByGameVersion($f['gameVersionIDs'])
            ->filterByHero($hero)
            ->filterByRealLeagueTier($realLeagueTier)
            ->filterByGameMap($f['gameMap'])
            ->excludeMirror($f['mirror'])
            ->filterByRegion($f['region'])
            ->where('level_twenty', '!=', 0)
            ->groupBy("{$table}.hero", 'level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty')
            ->get()
            ->map(function ($item) {
                return (object) [
                    'hero' => $item->hero,
                    'level_one' => $item->level_one,
                    'level_four' => $item->level_four,
                    'level_seven' => $item->level_seven,
                    'level_ten' => $item->level_ten,
                    'level_thirteen' => $item->level_thirteen,
                    'level_sixteen' => $item->level_sixteen,
                    'level_twenty' => $item->level_twenty,
                    'games_played' => $item->games_played,
                ];
            });
    }

    /** The SL rank source's games on the builds' level 1-10 paths, through BuildWinChance. */
    private function realRankBuildPaths(Request $request, $hero, array $realLeagueTier, $builds, string $statFilter)
    {
        if ($builds->isEmpty()) {
            return [];
        }

        $f = $this->buildFilters($request);
        $table = (new GlobalHeroTalentsRealRank)->getTable();

        $query = GlobalHeroTalentsRealRank::query()
            ->join('heroesprofile_globals.talent_combinations as talent_combinations', 'talent_combinations.talent_combination_id', '=', "{$table}.talent_combination_id")
            ->select("{$table}.win_loss", 'level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty')
            ->selectRaw("SUM({$table}.games_played) AS games_played")
            ->when($statFilter !== 'win_rate', function ($query) use ($statFilter, $table, $realLeagueTier) {
                if ($statFilter === 'game_time') {
                    return $query->selectRaw("SUM({$table}.game_time) - SUM({$table}.games_played * ".$this->gameTimeOffsetSql($table, $realLeagueTier).') as total_filter_type');
                }

                $column = str_replace('`', '``', $statFilter);

                return $query->selectRaw("SUM(`{$table}`.`{$column}`) as total_filter_type");
            })
            ->filterByGameVersion($f['gameVersionIDs'])
            ->filterByHero($hero)
            ->filterByRealLeagueTier($realLeagueTier)
            ->filterByGameMap($f['gameMap'])
            ->excludeMirror($f['mirror'])
            ->filterByRegion($f['region'])
            // Every game on each build's level 1-10 path: the pick shares at 13, 16 and 20 need the other choices too.
            ->where(function ($outerQuery) use ($builds) {
                foreach ($builds->unique(fn ($build) => $build->level_one.'-'.$build->level_four.'-'.$build->level_seven.'-'.$build->level_ten) as $build) {
                    $outerQuery->orWhere(function ($q) use ($build) {
                        $q->where('level_one', $build->level_one)
                            ->where('level_four', $build->level_four)
                            ->where('level_seven', $build->level_seven)
                            ->where('level_ten', $build->level_ten);
                    });
                }
            })
            ->groupBy("{$table}.win_loss", 'level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty')
            ->get()
            ->map(function ($item) {
                return (object) [
                    'win_loss' => $item->win_loss,
                    'level_one' => $item->level_one,
                    'level_four' => $item->level_four,
                    'level_seven' => $item->level_seven,
                    'level_ten' => $item->level_ten,
                    'level_thirteen' => $item->level_thirteen,
                    'level_sixteen' => $item->level_sixteen,
                    'level_twenty' => $item->level_twenty,
                    'games_played' => $item->games_played,
                    'total_filter_type' => $item->total_filter_type ?? null,
                ];
            });

        return BuildWinChance::compute($builds, $query, $statFilter !== 'win_rate');
    }

    /** Real SL tiers when the SL rank source is picked (empty for every tier), null for HP ranks. */
    private function realLeagueTierFor(Request $request): ?array
    {
        if ($request['rank_source'] !== 'sl') {
            return null;
        }

        return $this->globalDataService->getRealLeagueTierFilterValues($request['sl_rank']);
    }

    /** The real-rank tables are Storm League only, with no HP tiers or hero level. */
    private function applyRankFilters($query, $realLeagueTier, $gameType, $leagueTier, $heroLeagueTier, $roleLeagueTier, $heroLevel)
    {
        if (! is_null($realLeagueTier)) {
            return $query->filterByRealLeagueTier($realLeagueTier);
        }

        return $query->filterByGameType($gameType)
            ->filterByLeagueTier($leagueTier)
            ->filterByHeroLeagueTier($heroLeagueTier)
            ->filterByRoleLeagueTier($roleLeagueTier)
            ->filterByHeroLevel($heroLevel);
    }

    private function gameTimeOffsetSql($table, $realLeagueTier): string
    {
        return is_null($realLeagueTier) ? GameLength::offsetSql($table.'.game_type') : (string) GameLength::OFFSET;
    }

    private function normalizeStatFilter($statFilter): string
    {
        if (! is_string($statFilter)) {
            return 'win_rate';
        }

        $statFilter = trim($statFilter);

        if ($statFilter === '') {
            return 'win_rate';
        }

        if (! in_array($statFilter, StatFilterInputValidation::VALID_STAT_CODES, true)) {
            return 'win_rate';
        }

        return $statFilter;
    }
}
