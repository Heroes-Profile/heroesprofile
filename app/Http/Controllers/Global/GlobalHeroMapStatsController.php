<?php

namespace App\Http\Controllers\Global;

use App\Http\Controllers\Global\Concerns\HandlesAsyncGlobalQueries;
use App\Http\Controllers\Global\Concerns\ResolvesStatChange;
use App\Models\Map;
use App\Models\SeasonGameVersion;
use App\Rules\HeroInputValidation;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbGlobalFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class GlobalHeroMapStatsController extends GlobalsInputValidationController
{
    use HandlesAsyncGlobalQueries;
    use ResolvesStatChange;

    // reads analyticaldb, uncached (HandlesAsyncGlobalQueries)
    public const ANALYTICALDB_PAGE = true;

    // Bump when the cached data changes shape or maths, so old entries are skipped.
    private const MAP_STATS_CACHE_VERSION = 2;

    public function show(Request $request, $hero = null)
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

        $filters = $this->analyticalDbFilters($request, $gameVersionIDs);
        // One row per map already
        $filters->gameMap = null;
        $gameType = $filters->gameType;
        // None by in-game rank, as Hero Stats
        $groupSizeWhere = $request['rank_source'] === 'sl' ? '' : $this->groupSizeWhere($request['groupsize']);
        $heroWhere = $hero ? ' AND hero = '.(int) $hero : '';

        $data = $this->withNames(AnalyticalDb::rows(
            'SELECT hero AS hero_id, winner AS win_loss, game_map AS map_id, count() AS games_played FROM hp.games WHERE '.$filters->where().$groupSizeWhere.$heroWhere.' GROUP BY hero, game_map, winner'
        ));

        // Bans are per game, so a group size gets none, as Hero Stats
        $gamesPlayedPerMap = collect();
        $banData = collect();
        if ($groupSizeWhere === '') {
            $gamesPlayedPerMap = AnalyticalDb::rows(
                'SELECT game_map, count() AS games_played FROM hp.games WHERE '.$filters->where().' GROUP BY game_map'
            );

            // the calculator gave every player of the game 0.1 of each ban; ban_total, not bans: that alias would replace the column in ARRAY JOIN
            $banSummary = $filters->summaryWhere(bans: true);
            $banData = $this->withNames(AnalyticalDb::rows($banSummary !== null
                ? "SELECT hero AS hero_id, game_map AS map_id, sum(bans) AS ban_total FROM hp.global_bans WHERE $banSummary".($hero ? ' AND hero = '.(int) $hero : '').' GROUP BY hero, game_map'
                : 'SELECT ban.hero AS hero_id, game_map AS map_id, count() * 0.1 AS ban_total FROM hp.games ARRAY JOIN bans AS ban WHERE '.$filters->where(mirror: false, bans: true).' AND ban.hero != 0'.($hero ? ' AND ban.hero = '.(int) $hero : '').' GROUP BY hero_id, map_id'
            ))->map(function ($row) {
                $row->bans = $row->ban_total;

                return $row;
            });
        }

        // The hero's win rate on each map over the previous period, with the same filters
        $changeData = null;
        $previousIds = $this->previousGameVersionIds($request['timeframe_type'], $request['timeframe']);
        if ($previousIds !== null) {
            $previous = clone $filters;
            $previous->gameVersionIDs = $previousIds;
            $changeData = AnalyticalDb::rows(
                'SELECT game_map, countIf(winner = 1) / count() * 100 AS win_rate FROM hp.games WHERE '.$previous->where().$groupSizeWhere.$heroWhere.' GROUP BY game_map'
            )->keyBy('game_map');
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

        $filters = new AnalyticalDbGlobalFilters(
            $gameVersionIDs,
            $gameType,
            $request['league_tier'],
            $request['hero_league_tier'],
            $request['role_league_tier'],
            null,
            $request['hero_level'],
            $request['mirror'],
            $this->globalDataService->getRegionFilterValues($request['region']),
            mapLeagueTier: $request['map_league_tier'],
        );

        $data = AnalyticalDb::rows(
            'SELECT hero, game_map, winner AS win_loss, count() AS games_played FROM hp.games WHERE '.$filters->where().' GROUP BY hero, game_map, winner'
        );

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

    /** Adds the hero's name, and drops rows for unknown heroes or maps, as the joins did. */
    private function withNames($rows)
    {
        $heroes = $this->globalDataService->getHeroes()->keyBy('id');
        $maps = Map::all()->keyBy('map_id');

        return $rows->filter(fn ($row) => $heroes->has($row->hero_id) && $maps->has($row->map_id))
            ->map(function ($row) use ($heroes) {
                $row->name = $heroes[$row->hero_id]->name;

                return $row;
            })->values();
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
