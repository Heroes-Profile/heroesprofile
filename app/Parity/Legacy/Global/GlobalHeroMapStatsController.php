<?php

/*
 * Frozen copy of app/Http/Controllers/Global/GlobalHeroMapStatsController.php before the analyticaldb port (MySQL global_* tables), for
 * php artisan analyticaldb:parity. Delete with the parity command.
 */

namespace App\Parity\Legacy\Global;

use App\Http\Controllers\Global\Concerns\HandlesAsyncGlobalQueries;
use App\Http\Controllers\Global\Concerns\ResolvesStatChange;
use App\Http\Controllers\Global\GlobalsInputValidationController;
use App\Models\GlobalHeroMapChange;
use App\Models\GlobalHeroStats;
use App\Models\GlobalHeroStatsBans;
use App\Models\Map;
use App\Models\SeasonGameVersion;
use App\Rules\HeroInputValidation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class GlobalHeroMapStatsController extends GlobalsInputValidationController
{
    use HandlesAsyncGlobalQueries;
    use ResolvesStatChange;

    public const MINIMUM_PATCH = '2.47.0.75589';

    // Bump when the cached data changes shape or maths, so old entries are skipped.
    private const MAP_STATS_CACHE_VERSION = 2;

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
                        'status' => 'failure to validate inputs',
                    ];
                }
            }
        }
        $userinput = $this->globalDataService->getHeroModel($request['hero']);

        return view('Global.Hero.Map.globalHeroMapStats')
            ->with([
                'heroes' => $this->globalDataService->getHeroes(),
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
                'userinput' => $userinput,
                'filters' => $this->globalDataService->getFilterData(true, self::MINIMUM_PATCH),
                'gametypedefault' => $this->globalDataService->getGameTypeDefault('multi'),
                'advancedfiltering' => $this->globalDataService->getAdvancedFilterShowDefault(),
                'defaulttimeframetype' => $this->globalDataService->getDefaultTimeframeType(),
                'defaulttimeframe' => [$this->globalDataService->getDefaultTimeframe()],
                'urlparameters' => $request->all(),
            ]);
    }

    public function getHeroStatMapData(Request $request)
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

        $cacheKey = $this->globalCacheKey('GlobalHeroMapStats', $gameVersionIDs, $request->all(), self::MAP_STATS_CACHE_VERSION);

        return $this->asyncGlobalResponse($request, $cacheKey, $gameVersion, 'executeHeroStatMapData');
    }

    public function executeHeroStatMapData(Request $request)
    {
        $hero = $this->globalDataService->getHeroFilterValue($request['hero']);
        $gameVersion = $this->globalDataService->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']);
        $gameVersionIDs = SeasonGameVersion::whereIn('game_version', $gameVersion)->pluck('id')->toArray();
        $gameType = $this->globalDataService->getGameTypeFilterValues($request['game_type']);
        $leagueTier = $request['league_tier'];
        $heroLeagueTier = $request['hero_league_tier'];
        $roleLeagueTier = $request['role_league_tier'];
        $heroLevel = $request['hero_level'];
        $mirror = $request['mirror'];
        $region = $this->globalDataService->getRegionFilterValues($request['region']);

        $data = GlobalHeroStats::query()
            ->join('heroesprofile.heroes', 'heroesprofile.heroes.id', '=', 'global_hero_stats.hero')
            ->join('heroesprofile.maps', 'heroesprofile.maps.map_id', '=', 'global_hero_stats.game_map')
            ->select('heroesprofile.heroes.name', 'heroesprofile.heroes.id as hero_id', 'global_hero_stats.win_loss', 'heroesprofile.maps.map_id')
            ->selectRaw('SUM(global_hero_stats.games_played) as games_played')
            ->filterByGameVersion($gameVersionIDs)
            ->filterByGameType($gameType)
            ->filterByLeagueTier($leagueTier)
            ->filterByHeroLeagueTier($heroLeagueTier)
            ->filterByRoleLeagueTier($roleLeagueTier)
            ->filterByHeroLevel($heroLevel)
            ->excludeMirror($mirror)
            ->filterByRegion($region)
            ->filterByHero($hero)
            ->groupBy('win_loss')
            ->groupBy('hero')
            ->groupBy('map_id')
                // ->toSql();
            ->get();

        $gamesPlayedPerMap = GlobalHeroStats::query()
            ->select('game_map')
            ->selectRaw('SUM(global_hero_stats.games_played) as games_played')
            ->filterByGameVersion($gameVersionIDs)
            ->filterByGameType($gameType)
            ->filterByLeagueTier($leagueTier)
            ->filterByHeroLeagueTier($heroLeagueTier)
            ->filterByRoleLeagueTier($roleLeagueTier)
            ->filterByHeroLevel($heroLevel)
            ->excludeMirror($mirror)
            ->filterByRegion($region)
            ->groupBy('game_map')
            // ->toSql();
            ->get();

        $banData = GlobalHeroStatsBans::query()
            ->join('heroesprofile.heroes', 'heroesprofile.heroes.id', '=', 'global_hero_stats_bans.hero')
            ->join('heroesprofile.maps', 'heroesprofile.maps.map_id', '=', 'global_hero_stats_bans.game_map')
            ->select('heroesprofile.heroes.name', 'heroesprofile.heroes.id as hero_id', 'heroesprofile.maps.map_id')
            ->selectRaw('SUM(global_hero_stats_bans.bans) as bans')
            ->filterByGameVersion($gameVersionIDs)
            ->filterByGameType($gameType)
            ->filterByLeagueTier($leagueTier)
            ->filterByHeroLeagueTier($heroLeagueTier)
            ->filterByRoleLeagueTier($roleLeagueTier)
            ->filterByHeroLevel($heroLevel)
            ->filterByHero($hero)
            ->filterByRegion($region)
            ->groupBy('hero')
            ->groupBy('map_id')
            // ->toSql();
            ->get();

        $changeData = null;

        if (empty($mirror) && $this->checkIfChange($gameVersion, $region, $gameType, null, $leagueTier, $heroLeagueTier, $roleLeagueTier, $heroLevel)) {
            $changeData = GlobalHeroMapChange::query()
                ->filterByGameVersion($this->calculateGameVersionsForHeroChange($gameVersion))
                ->filterByGameType($gameType)
                ->filterByHero($hero)
                ->get()
                ->keyBy('game_map');
        }

        return $this->combineData($gameType, $hero, $data, $gamesPlayedPerMap, $banData, $changeData);
    }

    // Every hero's win rate on every map, for the table under the hero picker
    public function getAllHeroesMapData(Request $request)
    {
        $validator = Validator::make($request->all(), $this->globalsValidationRules($request['timeframe_type'], $request['timeframe']));

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $gameVersion = $this->globalDataService->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']);
        $gameVersionIDs = SeasonGameVersion::whereIn('game_version', $gameVersion)->pluck('id')->toArray();

        $cacheKey = $this->globalCacheKey('GlobalHeroMapStatsAll', $gameVersionIDs, $request->all(), self::MAP_STATS_CACHE_VERSION);

        return $this->asyncGlobalResponse($request, $cacheKey, $gameVersion, 'executeAllHeroesMapData');
    }

    public function executeAllHeroesMapData(Request $request)
    {
        $gameVersion = $this->globalDataService->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']);
        $gameVersionIDs = SeasonGameVersion::whereIn('game_version', $gameVersion)->pluck('id')->toArray();
        $gameType = $this->globalDataService->getGameTypeFilterValues($request['game_type']);

        $data = GlobalHeroStats::query()
            ->select('hero', 'game_map', 'win_loss')
            ->selectRaw('SUM(games_played) as games_played')
            ->filterByGameVersion($gameVersionIDs)
            ->filterByGameType($gameType)
            ->filterByLeagueTier($request['league_tier'])
            ->filterByHeroLeagueTier($request['hero_league_tier'])
            ->filterByRoleLeagueTier($request['role_league_tier'])
            ->filterByHeroLevel($request['hero_level'])
            ->excludeMirror($request['mirror'])
            ->filterByRegion($this->globalDataService->getRegionFilterValues($request['region']))
            ->groupBy('hero', 'game_map', 'win_loss')
            ->get();

        $maps = Map::all()->keyBy('map_id');
        $aramOnly = count($gameType) == 1 && $gameType[0] == '6';

        // Same as the single hero: an ARAM-only pick keeps only ARAM maps
        $data = $data->filter(fn ($row) => isset($maps[$row->game_map]) && (! $aramOnly || $maps[$row->game_map]->type == 'ARAM'));

        $heroes = $data->groupBy('hero')->map(function ($rows, $hero) {
            return [
                'hero_id' => (int) $hero,
                'maps' => $rows->groupBy('game_map')->map(function ($mapRows) {
                    $wins = $mapRows->where('win_loss', 1)->sum('games_played');
                    $gamesPlayed = $mapRows->sum('games_played');

                    return [
                        'win_rate' => $gamesPlayed ? round($wins / $gamesPlayed * 100, 2) : 0,
                        'games_played' => (int) $gamesPlayed,
                    ];
                }),
            ];
        })->values();

        return [
            'maps' => $data->pluck('game_map')->unique()
                ->map(fn ($mapId) => ['map_id' => (int) $mapId, 'name' => $maps[$mapId]->name])
                ->sortBy('name')
                ->values(),
            'heroes' => $heroes,
        ];
    }

    private function combineData($gameType, $hero, $data, $gamesPlayedPerMap, $banData, $changeData)
    {

        $filteredData = $data->filter(function ($item) use ($hero) {
            return $item->hero_id === $hero;
        });

        $mapData = Map::all();
        $mapData = $mapData->keyBy('map_id');

        $totalGamesPlayed = $filteredData->sum('games_played');

        return collect($filteredData)
            ->groupBy(function ($data) {
                return $data['name'].$data['map_id'];
            })
        // For some reason every hero has 1 game played in ARAM that isnt an ARAM map...something odd in my backend code
            ->filter(function ($group) use ($gameType, $mapData) {
                if (count($gameType) == 1 && $gameType[0] == '6') {
                    $firstItem = $group->first();

                    return $mapData[$firstItem['map_id']]['type'] == 'ARAM';
                }

                // Keep all other maps
                return true;
            })
            ->map(function ($group) use ($banData, $gamesPlayedPerMap, $mapData, $totalGamesPlayed, $changeData) {
                $firstItem = $group->first();

                $wins = $group->where('win_loss', 1)->sum('games_played');
                $losses = $group->where('win_loss', 0)->sum('games_played');
                $gamesPlayed = $wins + $losses;

                $matchingBan = $banData->first(function ($value) use ($firstItem) {
                    return $value['name'] === $firstItem['name'] && $value['map_id'] === $firstItem['map_id'];
                });
                $bans = $matchingBan ? round($matchingBan['bans']) : 0;

                $gameMapData = $gamesPlayedPerMap->where('game_map', $firstItem['map_id'])->first();
                $totalGamesForThisMap = $gameMapData ? $gameMapData->games_played / 10 : 0;

                $winRate = $gamesPlayed != 0 ? round(($wins / $gamesPlayed) * 100, 2) : 0;
                $change = $changeData ? $changeData->get($firstItem['map_id']) : null;

                return [
                    'name' => $mapData[$firstItem['map_id']]['name'],
                    'map' => $mapData[$firstItem['map_id']],
                    'win_rate' => $winRate,
                    'win_rate_change' => $change ? round($winRate - $change->win_rate, 2) : null,
                    'games_played' => $gamesPlayed,
                    'ban_rate' => $totalGamesForThisMap != 0 ? round(($bans / $totalGamesForThisMap) * 100, 2) : 0,
                    'total_games_played' => $totalGamesPlayed,
                ];
            })
            ->sortByDesc('win_rate')
            ->values()
            ->toArray();
    }
}
