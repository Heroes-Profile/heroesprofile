<?php

namespace App\Http\Controllers\Global;

use App\Http\Controllers\Controller;
use App\Models\SeasonGameVersion;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\GlobalTimeframeInputValidation;
use App\Rules\HeroInputValidation;
use App\Rules\HeroLevelInputValidation;
use App\Rules\RegionInputValidation;
use App\Rules\RoleInputValidation;
use App\Rules\SlRankInputValidation;
use App\Rules\StackSizeInputValidation;
use App\Rules\StatFilterInputValidation;
use App\Rules\StatFiltersInputValidation;
use App\Rules\TierInputByIDValidation;
use App\Rules\TierInputByNameValidation;
use App\Services\GlobalDataService;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbGlobalFilters;
use Illuminate\Http\Request;

class GlobalsInputValidationController extends Controller
{
    /** Oldest patch a page offers. Each page overrides it with where its own data starts. */
    public const MINIMUM_PATCH = GlobalDataService::MINIMUM_GLOBALS_PATCH;

    /** Solo spans two stored values; the rest map one to one. */
    protected const STACK_SIZES = [
        'Solo' => [0, 1],
        'Duo' => [2],
        '3 Players' => [3],
        '4 Players' => [4],
        '5 Players' => [5],
    ];

    /** The page's floor, or the in-game rank floor when that view is asked for. */
    protected function minimumPatch(): string
    {
        return request('rank_source') === 'sl' ? GlobalDataService::REAL_RANK_MINIMUM_PATCH : static::MINIMUM_PATCH;
    }

    public function globalValidationRulesURLParam($timeframeType, $timeframe)
    {
        return [
            'timeframe_type' => 'sometimes|in:minor,major,major_grouped',
            'timeframe' => ['sometimes', 'nullable', new GlobalTimeframeInputValidation($timeframeType, $this->minimumPatch())],
            'game_type' => ['sometimes', 'nullable', new GameTypeInputValidation],
            'region' => ['sometimes', 'nullable', new RegionInputValidation],
            'statfilter' => ['sometimes', 'nullable', new StatFilterInputValidation($timeframeType, $timeframe)],
            'statfilters' => ['sometimes', 'nullable', new StatFiltersInputValidation],
            'hero_level' => ['sometimes', 'nullable', new HeroLevelInputValidation],
            'hero' => ['sometimes', 'nullable', new HeroInputValidation],
            'role' => ['sometimes', 'nullable', new RoleInputValidation],
            'game_map' => ['sometimes', 'nullable', new GameMapInputValidation],
            'league_tier' => ['sometimes', 'nullable', new TierInputByNameValidation],
            'hero_league_tier' => ['sometimes', 'nullable', new TierInputByNameValidation],
            'role_league_tier' => ['sometimes', 'nullable', new TierInputByNameValidation],
            'map_league_tier' => ['sometimes', 'nullable', new TierInputByNameValidation],
            'mirror' => 'sometimes|in:null,0,1',
            'minimum_games' => 'sometimes|nullable|integer',
            'group_size' => ['sometimes', 'nullable', new StackSizeInputValidation],
            'rank_source' => 'sometimes|nullable|in:hp,sl',
            'sl_rank' => ['sometimes', 'nullable', new SlRankInputValidation],
        ];
    }

    public function globalsValidationRules($timeframeType, $timeframe)
    {
        return [
            'timeframe_type' => 'required|in:minor,major,major_grouped',
            'timeframe' => ['required', new GlobalTimeframeInputValidation($timeframeType, $this->minimumPatch())],
            'game_type' => ['required', new GameTypeInputValidation],
            'region' => ['sometimes', 'nullable', new RegionInputValidation],
            'statfilter' => ['sometimes', 'nullable', new StatFilterInputValidation($timeframeType, $timeframe)],
            'statfilters' => ['sometimes', 'nullable', new StatFiltersInputValidation],
            'hero_level' => ['sometimes', 'nullable', new HeroLevelInputValidation],
            'hero' => ['sometimes', 'nullable', new HeroInputValidation],
            'role' => ['sometimes', 'nullable', new RoleInputValidation],
            'game_map' => ['sometimes', 'nullable', new GameMapInputValidation],
            'league_tier' => ['sometimes', 'nullable', new TierInputByIDValidation],
            'hero_league_tier' => ['sometimes', 'nullable', new TierInputByIDValidation],
            'role_league_tier' => ['sometimes', 'nullable', new TierInputByIDValidation],
            'map_league_tier' => ['sometimes', 'nullable', new TierInputByIDValidation],
            'mirror' => 'sometimes|in:null,0,1',
            'groupsize' => ['sometimes', 'nullable', new StackSizeInputValidation],
            'rank_source' => 'sometimes|nullable|in:hp,sl',
            'sl_rank' => ['sometimes', 'nullable', new SlRankInputValidation],
        ];
    }

    /**
     * The request's filters on hp.games. By real Storm League rank (rank_source sl): Storm League only,
     * no HP tiers or hero level.
     *
     * @param  ?array  $gameType  The game types to use instead of the request's
     */
    protected function analyticalDbFilters(Request $request, array $gameVersionIDs, ?array $gameType = null): AnalyticalDbGlobalFilters
    {
        $gameMap = $this->globalDataService->getGameMapFilterValues($request['game_map']);
        $region = $this->globalDataService->getRegionFilterValues($request['region']);

        if ($request['rank_source'] === 'sl') {
            return new AnalyticalDbGlobalFilters($gameVersionIDs, [5], null, null, null, $gameMap, null, $request['mirror'], $region,
                $this->globalDataService->getRealLeagueTierFilterValues($request['sl_rank']));
        }

        return new AnalyticalDbGlobalFilters($gameVersionIDs, $gameType ?? $this->globalDataService->getGameTypeFilterValues($request['game_type']),
            $request['league_tier'], $request['hero_league_tier'], $request['role_league_tier'], $gameMap, $request['hero_level'], $request['mirror'], $region,
            mapLeagueTier: $request['map_league_tier']);
    }

    /**
     * The stat columns asked for: `statfilters` from the site (up to five), else the API's single `statfilter`.
     * Win rate is always there, so it's never one of them.
     *
     * @return array<int, string>
     */
    protected function statColumns(Request $request): array
    {
        $stats = $request['statfilters'] ?? $request['statfilter'] ?? [];
        $stats = is_string($stats) ? explode(',', $stats) : (array) $stats;

        return array_values(array_intersect(
            array_diff(StatFilterInputValidation::VALID_STAT_CODES, ['win_rate']),
            array_slice(array_unique($stats), 0, StatFiltersInputValidation::MAX)
        ));
    }

    /** " AND stack_size IN (...)" for the picked group sizes, or "" for none. Players' rows only: bans and draft are per game. */
    protected function groupSizeWhere($groupsize): string
    {
        $sizes = $this->getGroupSizeFilterValues($groupsize);

        return $sizes ? ' AND stack_size IN ('.AnalyticalDb::ints($sizes).')' : '';
    }

    /**
     * Stack sizes for one or more selected group sizes, or null for none. `All`, or every size
     * picked, means the same as selecting nothing.
     */
    protected function getGroupSizeFilterValues($groupsize)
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

    /**
     * Split game versions by their ID from season_game_versions table
     * Versions with ID >= threshold go to new table, others go to old table
     *
     * @param  array  $gameVersions  Array of game version strings
     * @param  int  $idThreshold  The ID threshold (default 250)
     * @return array [oldTableVersions, newTableVersions]
     */
    protected function splitGameVersionsByPatch($gameVersions, $idThreshold = 250)
    {
        $oldTableVersions = [];
        $newTableVersions = [];

        // Look up all game versions in the season_game_versions table to get their IDs
        $versionIds = SeasonGameVersion::whereIn('game_version', $gameVersions)
            ->pluck('id', 'game_version')
            ->toArray();

        foreach ($gameVersions as $version) {
            try {
                // Check if we have an ID for this version
                if (isset($versionIds[$version])) {
                    $versionId = $versionIds[$version];
                    if ($versionId >= $idThreshold) {
                        $newTableVersions[] = $version;
                    } else {
                        $oldTableVersions[] = $version;
                    }
                } else {
                    // If version not found in table, default to old table
                    $oldTableVersions[] = $version;
                }
            } catch (\Exception $e) {
                // If anything fails, default to old table
                $oldTableVersions[] = $version;
            }
        }

        return [$oldTableVersions, $newTableVersions];
    }
}
