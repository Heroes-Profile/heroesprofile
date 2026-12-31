<?php

namespace App\Http\Controllers\Global\Concerns;

use App\Models\SeasonGameVersion;
use App\Services\GlobalDataService;

// Change values come from CalculateChange, which only covers one unfiltered patch + game type, and skips Unranked Draft.
// analyticaldb pages instead compare against previousGameVersionIds() with the same filters.
trait ResolvesStatChange
{
    /**
     * The period a change compares against: as many timeframes, at the same level (builds, sub patches or majors), as
     * were picked, just before the earliest picked one. Its season_game_versions ids, or null when there's nothing before.
     */
    protected function previousGameVersionIds($timeframeType, $timeframes): ?array
    {
        $previous = $this->previousTimeframes($timeframeType, $timeframes);
        if ($previous === null) {
            return null;
        }

        $ids = SeasonGameVersion::whereIn('game_version', $this->globalDataService->getTimeframeFilterValues($timeframeType, $previous))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();

        return $ids ?: null;
    }

    /** The same period as timeframes, at the level picked */
    protected function previousTimeframes($timeframeType, $timeframes): ?array
    {
        $timeframes = array_values(array_filter((array) $timeframes));
        if ($timeframes === []) {
            return null;
        }

        // Each queryable build as the code it has at this level: the build itself, or its first parts (2.57 / 2.57.1)
        $parts = $timeframeType === 'minor' ? null : count(explode('.', $timeframes[0]));
        $versions = $this->globalDataService->queryableGameVersions(GlobalDataService::MINIMUM_GLOBALS_PATCH_OLDEST);
        usort($versions, 'version_compare');
        $codes = array_values(array_unique(array_map(
            fn ($version) => $parts === null ? $version : implode('.', array_slice(explode('.', $version), 0, $parts)),
            $versions
        )));

        $positions = array_keys(array_intersect($codes, $timeframes));
        if ($positions === [] || min($positions) === 0) {
            return null;
        }
        $earliest = min($positions);

        return array_slice($codes, max(0, $earliest - count($timeframes)), min(count($timeframes), $earliest));
    }

    private function checkIfChange($timeframe, $region, $game_type, $map, $league_tier, $hero_league_tier, $role_league_tier, $hero_level)
    {
        $timeframe = (array) $timeframe;
        $game_type = (array) $game_type;

        if (
            count($timeframe) == 1 &&
            count($game_type) == 1 &&
            $game_type[0] != 2 &&
            empty($region) &&
            empty($map) &&
            empty($league_tier) &&
            empty($hero_league_tier) &&
            empty($role_league_tier) &&
            empty($hero_level)
        ) {
            return true;
        }

        return false;
    }

    private function calculateGameVersionsForHeroChange($version)
    {
        try {
            [$major, $minor, $patch, $build] = explode('.', $version[0]);
            $major = (int) $major;
            $minor = (int) $minor;
            $patch = (int) $patch;
            $build = (int) $build;

            $previousVersion = SeasonGameVersion::played()
                ->where(function ($query) use ($major, $minor, $patch, $build) {
                    $query->where('major', '<', $major)
                        ->orWhere(function ($q) use ($major, $minor) {
                            $q->where('major', '=', $major)
                                ->where('minor', '<', $minor);
                        })
                        ->orWhere(function ($q) use ($major, $minor, $patch) {
                            $q->where('major', '=', $major)
                                ->where('minor', '=', $minor)
                                ->where('patch', '<', $patch);
                        })
                        ->orWhere(function ($q) use ($major, $minor, $patch, $build) {
                            $q->where('major', '=', $major)
                                ->where('minor', '=', $minor)
                                ->where('patch', '=', $patch)
                                ->where('build', '<', $build);
                        });
                })
                ->orderByDesc('major')
                ->orderByDesc('minor')
                ->orderByDesc('patch')
                ->orderByDesc('build')
                ->first();

            return $previousVersion ? [$previousVersion->game_version] : ['2.55.3.90670'];
        } catch (\Exception $e) {
            return ['2.55.3.90670'];
        }
    }
}
