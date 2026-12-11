<?php

namespace App\Http\Controllers\Global;

use App\Http\Controllers\Global\Concerns\HandlesAsyncGlobalQueries;
use App\Models\SeasonGameVersion;
use App\Rules\HeroInputValidation;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbGlobalFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class GlobalHeroMatchupStatsController extends GlobalsInputValidationController
{
    use HandlesAsyncGlobalQueries;

    // reads analyticaldb, uncached (HandlesAsyncGlobalQueries)
    public const ANALYTICALDB_PAGE = true;

    public const MINIMUM_PATCH = '2.47.0.75589';

    // Bump when the cached data changes shape or maths, so old entries are skipped.
    private const MATCHUP_STATS_CACHE_VERSION = 1;

    public function show(Request $request, $hero = null, $allyenemy = null)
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

        if (! is_null($hero) && ! is_null($allyenemy)) {
            $validationRules = [
                'hero' => ['required', new HeroInputValidation],
                'allyenemy' => ['required', new HeroInputValidation],
            ];

            $validator = Validator::make(['hero' => $hero, 'allyenemy' => $allyenemy], $validationRules);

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

        return view('Global.Matchups.globalMatchupsStats')->with([
            'heroes' => $this->globalDataService->getHeroes(),
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'userinput' => $userinput,
            'filters' => $this->globalDataService->getFilterData(true, self::MINIMUM_PATCH),
            'gametypedefault' => $this->globalDataService->getGameTypeDefault('multi'),
            'advancedfiltering' => $this->globalDataService->getAdvancedFilterShowDefault(),
            'defaulttimeframetype' => $this->globalDataService->getDefaultTimeframeType(),
            'defaulttimeframe' => [$this->globalDataService->getDefaultTimeframe()],
            'defaultbuildtype' => $this->globalDataService->getDefaultBuildType(),
            'urlparameters' => $request->all(),
        ]);
    }

    public function getHeroMatchupData(Request $request)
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

        $cacheKey = $this->globalCacheKey('GlobalMatchupStats', $gameVersionIDs, $request->all(), self::MATCHUP_STATS_CACHE_VERSION);

        return $this->asyncGlobalResponse($request, $cacheKey, $gameVersion, 'executeHeroMatchupData');
    }

    public function executeHeroMatchupData(Request $request)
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
        $role = $request['role'];

        $heroData = $this->globalDataService->getHeroes()->keyBy('id');

        $filters = new AnalyticalDbGlobalFilters($gameVersionIDs, $gameType, $leagueTier, $heroLeagueTier, $roleLeagueTier, $gameMap, $heroLevel, $mirror, $region);

        $allyData = $this->combineData($this->analyticalDbMatchups($filters, $hero, 'allies', 'ally'), 'ally', $hero, $role, $heroData);
        $enemyData = $this->combineData($this->analyticalDbMatchups($filters, $hero, 'enemies', 'enemy'), 'enemy', $hero, $role, $heroData);

        $allyDataKeyed = collect($allyData)->keyBy(function ($item) {
            return $item['hero']['name'];
        });

        $enemyDataKeyed = collect($enemyData)->keyBy(function ($item) {
            return $item['hero']['name'];
        });

        // Combine the collections
        $combinedData = $allyDataKeyed->map(function ($allyItem, $heroName) use ($enemyDataKeyed) {
            $enemyItem = $enemyDataKeyed->get($heroName);
            if ($enemyItem) {
                return [
                    'ally' => $allyItem,
                    'enemy' => $enemyItem,
                ];
            }

            return [
                'ally' => $allyItem,
                'enemy' => null,
            ];
        })->sortKeys()->values()->toArray();

        $data = ['ally' => $allyData, 'enemy' => $enemyData, 'combined' => $combinedData];

        $heroWinRates = $this->globalDataService->getAllHeroesGlobalWinRates($request);
        $heroDataByName = collect($heroWinRates)->keyBy('name');

        foreach ($data['combined'] as &$combinedEntry) {
            if (isset($heroDataByName[$combinedEntry['ally']['hero']['name']])) {
                $combinedEntry['ally']['stats'] = $heroDataByName[$combinedEntry['ally']['hero']['name']];
            }

            if (isset($heroDataByName[$combinedEntry['enemy']['hero']['name']])) {
                $combinedEntry['enemy']['stats'] = $heroDataByName[$combinedEntry['enemy']['hero']['name']];
            }
        }

        return $data;
    }

    /**
     * Games per other hero on the hero's own team (allies) or the other team (enemies), split by win_loss.
     * The calculator wrote one row per player pair, so a hero on both sides counts as an enemy too.
     */
    private function analyticalDbMatchups(AnalyticalDbGlobalFilters $filters, $hero, string $column, string $alias)
    {
        return AnalyticalDb::rows(
            "SELECT other AS $alias, winner AS win_loss, count() AS games_played FROM hp.games ARRAY JOIN $column AS other
             WHERE ".$filters->where().' AND hero = '.AnalyticalDb::ints($hero)." GROUP BY $alias, win_loss ORDER BY $alias, win_loss"
        );
    }

    private function combineData($data, $type, $heroID, $role, $heroData)
    {

        $combinedData = collect($data)->groupBy($type)->map(function ($group) use ($type, $heroData, $role) {
            $firstItem = $group->first();
            $wins = $group->where('win_loss', 1)->sum('games_played');
            $losses = $group->where('win_loss', 0)->sum('games_played');
            $gamesPlayed = $wins + $losses;

            $winRate = $gamesPlayed != 0 ? ($wins / $gamesPlayed) * 100 : 0;
            $winRate = $type == 'ally' ? $winRate : 100 - $winRate;

            if ($role && ($heroData[$firstItem[$type]]['new_role'] != $role)) {
                return null;
            }

            return [
                'hero' => $heroData[$firstItem[$type]],
                'role' => $heroData[$firstItem[$type]]['new_role'],
                'wins' => $wins,
                'losses' => $losses,
                'games_played' => $gamesPlayed,
                'win_rate' => round($winRate, 2),
                'hovertext' => $type == 'ally' ? 'Won while on a team with '.$heroData[$firstItem[$type]]['name'].' '.round($winRate, 2).'%'.' of the time.' : 'Lost against a team with '.$heroData[$firstItem[$type]]['name'].' '.round($winRate, 2).'%'.' of games.',
            ];
        })->filter()->sortByDesc('win_rate')->values()->toArray();

        $notFound = [];
        $existingHeroIds = collect($combinedData)->pluck('hero.id')->flip();

        foreach ($heroData as $hero) {
            if ($role && ($hero['new_role'] != $role)) {
                continue;
            }

            if (! isset($existingHeroIds[$hero->id]) && $heroID != $hero->id) {
                $notFound[] = $hero;
            }
        }

        foreach ($notFound as $hero) {
            $combinedData[] = [
                'hero' => $hero,
                'wins' => 0,
                'losses' => 0,
                'games_played' => 0,
                'win_rate' => 0.0,
                'hovertext' => '',
            ];
        }

        return $combinedData;

    }
}
