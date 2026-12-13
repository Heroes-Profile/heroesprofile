<?php

namespace App\Http\Controllers\Global;

use App\Http\Controllers\Global\Concerns\HandlesAsyncGlobalQueries;
use App\Http\Controllers\Global\Concerns\ResolvesStatChange;
use App\Models\Composition;
use App\Models\GameType;
use App\Models\MMRTypeID;
use App\Models\SeasonGameVersion;
use App\Rules\HeroInputValidation;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbGlobalFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class GlobalCompositionsController extends GlobalsInputValidationController
{
    use HandlesAsyncGlobalQueries;

    // reads analyticaldb, uncached (HandlesAsyncGlobalQueries)
    public const ANALYTICALDB_PAGE = true;

    use ResolvesStatChange;

    // The player's team's five roles sorted by name (the calculator sorted them by mmr_type_id and looked the set up in compositions)
    public const COMPOSITION_ROLES = 'arraySort(arrayPushBack(ally_roles, role))';

    public const MINIMUM_PATCH = '2.47.0.75589';

    // Bump when the cached data changes shape or maths, so old entries are skipped.
    private const COMPOSITION_STATS_CACHE_VERSION = 2;

    private const TOP_HEROES_CACHE_VERSION = 1;

    public function show(Request $request)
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

        return view('Global.Compositions.compositionsStats')
            ->with([
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
                'filters' => $this->globalDataService->getFilterData(true, self::MINIMUM_PATCH),
                'gametypedefault' => $this->globalDataService->getGameTypeDefault('multi'),
                'advancedfiltering' => $this->globalDataService->getAdvancedFilterShowDefault(),
                'defaulttimeframetype' => $this->globalDataService->getDefaultTimeframeType(),
                'defaulttimeframe' => [$this->globalDataService->getDefaultTimeframe()],
                'defaultbuildtype' => $this->globalDataService->getDefaultBuildType(),
                'urlparameters' => $request->all(),
                'heroes' => $this->globalDataService->getHeroes(),

            ]);

    }

    public function getCompositionsData(Request $request)
    {

        // return response()->json($request->all());

        $validationRules = array_merge($this->globalsValidationRules($request['timeframe_type'], $request['timeframe']), [
            'hero' => ['sometimes', 'nullable', new HeroInputValidation],
            'minimum_games' => 'required|integer',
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

        $cacheKey = $this->globalCacheKey('GlobalCompositionStats', $gameVersionIDs, $request->all(), self::COMPOSITION_STATS_CACHE_VERSION);

        return $this->asyncGlobalResponse($request, $cacheKey, $gameVersion, 'executeCompositionsData');
    }

    public function executeCompositionsData(Request $request)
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
        $mirror = $request['mirror'];
        $minimumGames = $request['minimum_games'];

        $filters = new AnalyticalDbGlobalFilters($gameVersionIDs, $gameType, $leagueTier, $heroLeagueTier, $roleLeagueTier, $gameMap, $heroLevel, $mirror, $region);
        $where = $filters->where().(is_null($hero) ? '' : ' AND hero = '.(int) $hero);

        // One row per player, as global_compositions counted them
        $compositionIDs = self::compositionIDs();
        $compositions = Composition::all()->keyBy('composition_id');
        $data = AnalyticalDb::rows(
            'SELECT '.self::COMPOSITION_ROLES." AS roles, winner AS win_loss, count() AS games_played FROM hp.games WHERE $where GROUP BY roles, win_loss"
        )->map(function ($row) use ($compositionIDs, $compositions) {
            $row->composition_id = $compositionIDs[implode(',', $row->roles)] ?? 0;
            $row->composition = $compositions->get($row->composition_id);

            return $row;
        });

        $roleData = MMRTypeID::all();
        $roleData = $roleData->keyBy('mmr_type_id');

        // Each composition's win rate over the previous period, with the same filters
        $changeData = null;
        $previousIds = $this->previousGameVersionIds($request['timeframe_type'], $request['timeframe']);
        if ($previousIds !== null) {
            $previous = clone $filters;
            $previous->gameVersionIDs = $previousIds;
            $changeData = AnalyticalDb::rows(
                'SELECT '.self::COMPOSITION_ROLES.' AS roles, countIf(winner = 1) / count() * 100 AS win_rate FROM hp.games WHERE '
                    .$previous->where().(is_null($hero) ? '' : ' AND hero = '.(int) $hero).' GROUP BY roles'
            )->keyBy(fn ($row) => $compositionIDs[implode(',', $row->roles)] ?? 0);
        }

        $totalGamesPlayed = $hero ? (collect($data)->sum('games_played')) : (collect($data)->sum('games_played') / 5);

        // Role sets without a compositions row count towards the total only; the calculator added them to compositions
        $filteredData = collect($data)
            ->filter(fn ($row) => $row->composition)
            ->groupBy('composition_id')
            ->map(function ($group) use ($totalGamesPlayed, $roleData, $minimumGames, $hero, $changeData) {
                $wins = $hero ? $group->where('win_loss', 1)->sum('games_played') : $group->where('win_loss', 1)->sum('games_played') / 5;
                $losses = $hero ? $group->where('win_loss', 0)->sum('games_played') : $group->where('win_loss', 0)->sum('games_played') / 5;
                $gamesPlayed = ($wins + $losses);

                if ($gamesPlayed < $minimumGames) {
                    return null;
                }
                $winRate = 0;
                if ($gamesPlayed > 0) {
                    $winRate = (($wins) / $gamesPlayed) * 100;
                }

                $popularity = round(($gamesPlayed / $totalGamesPlayed) * 100, 2);

                $compositionData = $group->first()['composition'];

                $change = $changeData ? $changeData->get($group->first()['composition_id']) : null;

                $role_one = $roleData[$group->first()['composition']['role_one']];
                $role_two = $roleData[$group->first()['composition']['role_two']];
                $role_three = $roleData[$group->first()['composition']['role_three']];
                $role_four = $roleData[$group->first()['composition']['role_four']];
                $role_five = $roleData[$group->first()['composition']['role_five']];

                return [
                    'composition_id' => $group->first()['composition_id'],
                    'wins' => $wins,
                    'losses' => $losses,
                    'win_rate' => round($winRate, 2),
                    'win_rate_change' => $change ? round(round($winRate, 2) - $change->win_rate, 2) : null,
                    'games_played' => round($gamesPlayed),
                    'popularity' => $popularity,
                    'role_one' => $role_one,
                    'role_two' => $role_two,
                    'role_three' => $role_three,
                    'role_four' => $role_four,
                    'role_five' => $role_five,
                ];
            })
            ->filter()
            ->sortByDesc('win_rate')
            ->values()
            ->toArray();

        return $filteredData;
    }

    public function getTopHeroData(Request $request)
    {
        // return response()->json($request->all());

        $validationRules = array_merge($this->globalsValidationRules($request['timeframe_type'], $request['timeframe']), [
            'hero' => ['sometimes', 'nullable', new HeroInputValidation],
            'minimum_games' => 'required|integer',
            'composition_id' => 'required|integer',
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

        $cacheKey = $this->globalCacheKey('GlobalCompositionTopHeroes', $gameVersionIDs, $request->all(), self::TOP_HEROES_CACHE_VERSION);

        return $this->asyncGlobalResponse($request, $cacheKey, $gameVersion, 'executeTopHeroData');
    }

    public function executeTopHeroData(Request $request)
    {
        $gameVersionIDs = SeasonGameVersion::whereIn('game_version', $this->globalDataService->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']))->pluck('id')->toArray();
        $gameType = GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->toArray();
        $leagueTier = $request['league_tier'];
        $heroLeagueTier = $request['hero_league_tier'];
        $roleLeagueTier = $request['role_league_tier'];
        $gameMap = $this->globalDataService->getGameMapFilterValues($request['game_map']);
        $heroLevel = $request['hero_level'];
        $region = $this->globalDataService->getRegionFilterValues($request['region']);
        $mirror = $request['mirror'];
        $compositionID = $request['composition_id'];

        $roles = self::compositionRoles($compositionID);
        if ($roles === null) {
            return [];
        }

        $filters = new AnalyticalDbGlobalFilters($gameVersionIDs, $gameType, $leagueTier, $heroLeagueTier, $roleLeagueTier, $gameMap, $heroLevel, $mirror, $region);
        $data = AnalyticalDb::rows(
            'SELECT hero, count() AS games_played FROM hp.games WHERE '.$filters->where().' AND '.self::COMPOSITION_ROLES.' = '.$roles.' GROUP BY hero'
        )->map(function ($row) {
            // MySQL's SUM came back as a string
            $row->games_played = (string) $row->games_played;

            return $row;
        });

        $heroData = $this->globalDataService->getHeroes();
        $heroData = $heroData->keyBy('id');

        $data = $data->map(function ($item) use ($heroData) {
            $item['role'] = $heroData[$item->hero]['new_role'];
            $item['name'] = $heroData[$item->hero]['name'];
            $item['herodata'] = $heroData[$item->hero];

            return $item;
        });

        // Group the data by role
        $groupedData = $data->groupBy('role');

        // Filter and sort each group, then exclude empty groups
        $result = $groupedData->map(function ($group, $role) {
            return $group->sortByDesc('games_played')->values();
        })->reject(function ($group) {
            return $group->isEmpty();
        })->toArray();

        return $result;
    }

    /**
     * composition_id by its role names as COMPOSITION_ROLES sorts them, comma-joined.
     *
     * @return array<string, int>
     */
    public static function compositionIDs(): array
    {
        $roleNames = MMRTypeID::all()->pluck('name', 'mmr_type_id');

        $ids = [];
        foreach (Composition::all() as $composition) {
            $names = [];
            foreach (['role_one', 'role_two', 'role_three', 'role_four', 'role_five'] as $column) {
                $names[] = (string) ($roleNames[$composition->{$column}] ?? '');
            }
            sort($names, SORT_STRING);
            $ids[implode(',', $names)] = (int) $composition->composition_id;
        }

        return $ids;
    }

    /** A composition's sorted role names as a ClickHouse array literal, for comparing with COMPOSITION_ROLES. */
    private static function compositionRoles($compositionID): ?string
    {
        $key = array_search((int) $compositionID, self::compositionIDs(), true);
        if ($key === false) {
            return null;
        }

        return '['.implode(', ', array_map(fn ($name) => "'".addcslashes($name, "'\\")."'", explode(',', $key))).']';
    }
}
