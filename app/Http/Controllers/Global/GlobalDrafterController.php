<?php

namespace App\Http\Controllers\Global;

use App\Http\Controllers\Global\Concerns\HandlesAsyncGlobalQueries;
use App\Models\Composition;
use App\Models\MMRTypeID;
use App\Models\SeasonGameVersion;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbGlobalFilters;
use App\Support\DraftHeroStrength;
use App\Support\DraftMatchups;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class GlobalDrafterController extends GlobalsInputValidationController
{
    use HandlesAsyncGlobalQueries;

    // reads analyticaldb, uncached (HandlesAsyncGlobalQueries)
    public const ANALYTICALDB_PAGE = true;

    // Bump when the cached data changes shape or maths, so old entries are skipped.
    public const DRAFT_ORDER_CACHE_VERSION = 1;

    public const HERO_STRENGTH_CACHE_VERSION = 1;

    public const COMPOSITION_CACHE_VERSION = 2;

    public const MATCHUPS_CACHE_VERSION = 1;

    public function show(Request $request)
    {
        return view('Drafter.drafter')
            ->with([
                'heroes' => $this->globalDataService->getHeroes(),
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
                'filters' => $this->globalDataService->getFilterData(true, self::MINIMUM_PATCH),
                'gametypedefault' => ['sl'],
                'defaulttimeframe' => [$this->globalDataService->getDefaultTimeframe()],
                // The filters and the draft so far, so a reload or a shared link opens the same draft
                'urlparameters' => $request->all(),
            ]);
    }

    public function getDraftOrderData(Request $request)
    {
        return $this->draftResponse($request, 'DrafterDraftOrder', self::DRAFT_ORDER_CACHE_VERSION, 'executeDraftOrderData');
    }

    public function getHeroStrength(Request $request)
    {
        return $this->draftResponse($request, 'DrafterHeroStrength', self::HERO_STRENGTH_CACHE_VERSION, 'executeHeroStrength');
    }

    public function getCompositionData(Request $request)
    {
        return $this->draftResponse($request, 'DrafterComposition', self::COMPOSITION_CACHE_VERSION, 'executeCompositionData');
    }

    private function draftResponse(Request $request, string $prefix, int $version, string $method)
    {
        $validator = Validator::make($request->all(), $this->globalsValidationRules($request['timeframe_type'], $request['timeframe']));

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $gameVersion = $this->globalDataService->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']);
        $gameVersionIDs = SeasonGameVersion::whereIn('game_version', $gameVersion)->pluck('id')->toArray();
        $cacheKey = $this->globalCacheKey($prefix, $gameVersionIDs, $request->all(), $version);

        return $this->asyncGlobalResponse($request, $cacheKey, $gameVersion, $method);
    }

    private function draftFilters(Request $request): AnalyticalDbGlobalFilters
    {
        $gameVersion = $this->globalDataService->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']);
        $gameVersionIDs = SeasonGameVersion::whereIn('game_version', $gameVersion)->pluck('id')->toArray();

        return new AnalyticalDbGlobalFilters(
            $gameVersionIDs,
            GlobalDraftController::draftGameTypes($this->globalDataService->getGameTypeFilterValues($request['game_type'])),
            $request['league_tier'],
            $request['hero_league_tier'],
            $request['role_league_tier'],
            $this->globalDataService->getGameMapFilterValues($request['game_map']),
            $request['hero_level'],
            null,
            $this->globalDataService->getRegionFilterValues($request['region']),
            mapLeagueTier: $request['map_league_tier'],
        );
    }

    public function executeHeroStrength(Request $request): array
    {
        // Apply player filters to each hero's own games, as Global Hero Stats does.
        // Count everyone they encountered in those games, including players outside the filter.
        $where = $this->draftFilters($request)->where();
        $rows = AnalyticalDb::rows(
            "WITH arrayConcat(allies, enemies) AS others
             SELECT hero, count() AS games, sum(winner) AS wins,
                    sumMap(mapFromArrays(allies, arrayWithConstant(length(allies), 1))) AS ally_games,
                    sumMap(mapFromArrays(enemies, arrayWithConstant(length(enemies), 1))) AS enemy_games,
                    sumMap(mapFromArrays(others, arrayWithConstant(length(others), winner))) AS shared_wins
             FROM hp.games WHERE $where GROUP BY hero ORDER BY hero"
        );

        return DraftHeroStrength::rates($rows->keyBy('hero')->all());
    }

    /**
     * How each hero does with and against each other hero (DraftMatchups), over every map: one map has too few games
     * of a pair. From the Hero Overview's per-patch counts, so it takes only the timeframe and game type.
     */
    public function executeMatchups(Request $request): array
    {
        $filters = $this->draftFilters($request);

        return DraftMatchups::effects(AnalyticalDb::rows(
            'SELECT hero, other_hero, ally, sum(games) AS games, sum(wins) AS wins FROM hp.hero_patch_matchups
             WHERE game_version_id IN ('.AnalyticalDb::ints($filters->gameVersionIDs ?: [-1]).') AND game_type IN ('.AnalyticalDb::ints($filters->gameType ?: [-1]).')
             GROUP BY hero, other_hero, ally SETTINGS prefer_column_name_to_alias = 1'
        ));
    }

    /**
     * Pick counts for every hero at every draft position, keyed pick_number => hero_id => count.
     */
    public function executeDraftOrderData(Request $request)
    {
        $filters = $this->draftFilters($request);
        // grouped on d.*, not the aliases: hero is also a column (prefer_column_name_to_alias)
        $summary = $filters->summaryWhere();
        $rows = AnalyticalDb::rows($summary !== null
            ? 'SELECT hero, pick_number, sum(games) AS total FROM hp.global_draft WHERE '.$summary.' GROUP BY hero, pick_number ORDER BY pick_number, hero'
            : 'SELECT d.hero AS hero, d.pick_number AS pick_number, count() * 0.2 AS total FROM hp.games ARRAY JOIN draft_order AS d
             WHERE '.GlobalDraftController::draftWhere($filters).' AND d.hero != 0 GROUP BY d.hero, d.pick_number ORDER BY d.pick_number, d.hero'
        );

        $data = [];
        foreach ($rows as $row) {
            $data[$row->pick_number][$row->hero] = (float) $row->total;
        }

        // An object keyed by pick number, as before, even when every pick from 0 is present
        return (object) $data;
    }

    /**
     * Every played composition with its role names, total games and games per hero,
     * keyed composition_id => ['roles', 'games', 'heroes' => hero_id => games].
     */
    public function executeCompositionData(Request $request)
    {
        $gameVersion = $this->globalDataService->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']);
        $gameVersionIDs = SeasonGameVersion::whereIn('game_version', $gameVersion)->pluck('id')->toArray();

        $filters = new AnalyticalDbGlobalFilters(
            $gameVersionIDs,
            $this->globalDataService->getGameTypeFilterValues($request['game_type']),
            $request['league_tier'],
            $request['hero_league_tier'],
            $request['role_league_tier'],
            $this->globalDataService->getGameMapFilterValues($request['game_map']),
            $request['hero_level'],
            $request['mirror'],
            $this->globalDataService->getRegionFilterValues($request['region']),
            mapLeagueTier: $request['map_league_tier'],
        );
        $compositionIDs = GlobalCompositionsController::compositionIDs();
        $rows = AnalyticalDb::rows(
            'SELECT '.GlobalCompositionsController::COMPOSITION_ROLES.' AS roles, hero, count() AS games_played FROM hp.games WHERE '.$filters->where().' GROUP BY roles, hero'
        )->map(function ($row) use ($compositionIDs) {
            $row->composition_id = $compositionIDs[implode(',', $row->roles)] ?? 0;

            return $row;
        });

        if ($rows->isEmpty()) {
            return [];
        }

        $roleNames = MMRTypeID::all()->pluck('name', 'mmr_type_id');
        $compositions = Composition::whereIn('composition_id', $rows->pluck('composition_id')->unique())->get()->keyBy('composition_id');

        $data = [];
        foreach ($rows as $row) {
            $composition = $compositions[$row->composition_id] ?? null;
            if (! $composition) {
                continue;
            }

            if (! isset($data[$row->composition_id])) {
                $data[$row->composition_id] = [
                    'roles' => collect([$composition->role_one, $composition->role_two, $composition->role_three, $composition->role_four, $composition->role_five])
                        ->map(fn ($roleID) => $roleNames[$roleID] ?? null)
                        ->filter()
                        ->values()
                        ->toArray(),
                    'games' => 0,
                    'heroes' => [],
                ];
            }

            $data[$row->composition_id]['games'] += (float) $row->games_played;
            if ($row->hero) {
                $data[$row->composition_id]['heroes'][$row->hero] = (float) $row->games_played;
            }
        }

        return $data;
    }
}
