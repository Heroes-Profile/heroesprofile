<?php

namespace App\Support;

use App\Services\GlobalDataService;
use Illuminate\Support\Collection;

/**
 * The Win chance algorithm: how many wins and losses each full talent build gets, counting games that ended before
 * level 20 towards the builds they could have become.
 */
class BuildWinChance
{
    /**
     * Every game on the builds' level 1-10 paths, as compute()'s $rows (levels 13-20 as t13, t16, t20).
     *
     * $keys: columns to group by before the talents, hero among them. $paths: each build's key values, then its talents
     * at 1, 4, 7 and 10. $stat: more sums, starting with a comma
     */
    public static function pathsSql(string $where, array $keys, array $paths, array $heroIds, string $stat = ''): string
    {
        $groups = implode(', ', $keys);
        $pathColumns = [...$keys, 'level_one', 'level_four', 'level_seven', 'level_ten'];
        $paths = implode(', ', array_unique(array_map(fn ($path) => '('.AnalyticalDb::ints($path).')', $paths)));
        $heroes = AnalyticalDb::ints($heroIds);

        // t13/t16/t20, not the column names: the column would be read in GROUP BY instead of the alias
        return "SELECT $groups, winner AS win_loss, level_one, level_four, level_seven, level_ten,
                ifNull(level_thirteen, 0) AS t13, if(t13 = 0, 0, ifNull(level_sixteen, 0)) AS t16, if(t16 = 0, 0, ifNull(level_twenty, 0)) AS t20,
                count() AS games_played$stat
             FROM hp.games
             WHERE ".$where." AND hero IN ($heroes) AND (".implode(', ', $pathColumns).") IN ($paths)
             GROUP BY $groups, win_loss, level_one, level_four, level_seven, level_ten, t13, t16, t20
             ORDER BY $groups, win_loss, level_one, level_four, level_seven, level_ten, t13, t16, t20";
    }

    /**
     * What the Talents page shows for one build of compute()'s answer: its games, win chance and the ± on it.
     *
     * @return array{games_played: int, win_rate: float, confidence_interval: float}
     */
    public static function summary(array $data): array
    {
        $games = $data['wins'] + $data['losses'];
        $winRate = $games > 0 ? $data['wins'] / $games : 0;
        // Hero Stats' ± on the effective game count: games that ended before level 20 count for less
        $weightSquared = $data['weight_squared'] ?? 0;
        $effective = $weightSquared > 0 ? $games * $games / $weightSquared : 0;

        return [
            'games_played' => (int) round($games),
            'win_rate' => round($winRate * 100, 2),
            'confidence_interval' => round(app(GlobalDataService::class)->calculateWinRateConfidenceInterval($winRate * $effective, $effective), 2),
        ];
    }

    /**
     * $builds: full builds (level_one ... level_twenty). $rows: every game on each build's level 1-10 path as
     * (win_loss, level_one ... level_twenty, games_played, total_filter_type), 0 for a level not reached.
     *
     * weight_squared: each game's weight squared, summed, for the effective game count (games_played² / weight_squared)
     * the confidence range uses. full_games: games that reached level 20 on exactly this build.
     *
     * @return array<string, array{wins: float, losses: float, total_filter_type: float, weight_squared: float, full_games: int}> keyed "l1-l4-l7-l10-l13-l16-l20"
     */
    public static function compute(Collection $builds, Collection $rows, bool $withFilterTotal = false): array
    {
        // A game that ended before level 20 counts towards a build by the share of players on its
        // path who went on to pick that build's remaining talents, so it adds up to one game across
        // every build it could have become rather than one game in each.
        $buildDataMap = [];
        foreach ($builds as $build) {
            $fullBuildKey = $build->level_one.'-'.$build->level_four.'-'.$build->level_seven.'-'.
                            $build->level_ten.'-'.$build->level_thirteen.'-'.$build->level_sixteen.'-'.
                            $build->level_twenty;

            $pathRows = $rows->filter(fn ($row) => $row->level_one == $build->level_one &&
                $row->level_four == $build->level_four &&
                $row->level_seven == $build->level_seven &&
                $row->level_ten == $build->level_ten);

            $share = function ($picked, $reached) use ($pathRows) {
                $reachedGames = $pathRows->filter($reached)->sum('games_played');

                return $reachedGames > 0 ? $pathRows->filter($picked)->sum('games_played') / $reachedGames : 0;
            };

            $shareThirteen = $share(
                fn ($row) => $row->level_thirteen == $build->level_thirteen,
                fn ($row) => $row->level_thirteen != 0
            );
            $shareSixteen = $share(
                fn ($row) => $row->level_thirteen == $build->level_thirteen && $row->level_sixteen == $build->level_sixteen,
                fn ($row) => $row->level_thirteen == $build->level_thirteen && $row->level_sixteen != 0
            );
            $shareTwenty = $share(
                fn ($row) => $row->level_thirteen == $build->level_thirteen && $row->level_sixteen == $build->level_sixteen && $row->level_twenty == $build->level_twenty,
                fn ($row) => $row->level_thirteen == $build->level_thirteen && $row->level_sixteen == $build->level_sixteen && $row->level_twenty != 0
            );

            $buildDataMap[$fullBuildKey] = [
                'wins' => 0,
                'losses' => 0,
                'total_filter_type' => 0,
                'weight_squared' => 0,
                'full_games' => 0,
            ];

            foreach ($pathRows as $row) {
                if ($row->level_thirteen == 0) {
                    $weight = $shareThirteen * $shareSixteen * $shareTwenty;
                } elseif ($row->level_thirteen != $build->level_thirteen) {
                    continue;
                } elseif ($row->level_sixteen == 0) {
                    $weight = $shareSixteen * $shareTwenty;
                } elseif ($row->level_sixteen != $build->level_sixteen) {
                    continue;
                } elseif ($row->level_twenty == 0) {
                    $weight = $shareTwenty;
                } elseif ($row->level_twenty == $build->level_twenty) {
                    $weight = 1;
                } else {
                    continue;
                }

                $buildDataMap[$fullBuildKey]['wins'] += $row->win_loss == 1 ? $row->games_played * $weight : 0;
                $buildDataMap[$fullBuildKey]['losses'] += $row->win_loss == 0 ? $row->games_played * $weight : 0;
                $buildDataMap[$fullBuildKey]['total_filter_type'] += $withFilterTotal ? ($row->total_filter_type ?? 0) * $weight : 0;
                $buildDataMap[$fullBuildKey]['weight_squared'] += $row->games_played * $weight * $weight;
                $buildDataMap[$fullBuildKey]['full_games'] += $row->level_twenty == $build->level_twenty ? $row->games_played : 0;
            }
        }

        return $buildDataMap;
    }
}
