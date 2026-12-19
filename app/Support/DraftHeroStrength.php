<?php

namespace App\Support;

/** Historical hero win rates adjusted for the average strength of their usual allies and opponents. */
final class DraftHeroStrength
{
    // At 100 games, changing one result moves an individual win rate by at most one percentage point.
    private const MIN_GAMES = 100;

    /**
     * @param  array  $heroes  Filtered totals and encounter counts keyed by hero ID.
     * @return array<int, float> Adjusted percentages keyed by hero ID.
     */
    public static function rates(array $heroes): array
    {
        $rates = [];
        foreach ($heroes as $id => $hero) {
            if ($hero['games'] < self::MIN_GAMES) {
                continue;
            }

            $allies = self::average($hero['ally_games'], $id, $heroes);
            $enemies = self::average($hero['enemy_games'], $id, $heroes);
            if ($allies === null || $enemies === null) {
                continue;
            }

            // Average each side separately: there are four allies and five opponents.
            $rate = $hero['wins'] / $hero['games'] + $enemies - $allies;
            $rates[$id] = round(100 * max(0, min(1, $rate)), 2);
        }

        return $rates;
    }

    /** Weight each other hero by how often it appeared on this side of the matchup. */
    private static function average(array $appearances, int $id, array $heroes): ?float
    {
        $total = 0;
        $count = 0;
        foreach ($appearances as $otherId => $weight) {
            $other = $heroes[$otherId] ?? null;
            if (! $other) {
                continue;
            }

            // Use only the other hero's games without this hero on either side. Otherwise a win
            // would also improve the apparent strength of the allies and weaken the opponents.
            $games = $other['games'] - ($other['ally_games'][$id] ?? 0) - ($other['enemy_games'][$id] ?? 0);
            if ($games < self::MIN_GAMES) {
                continue;
            }

            $wins = $other['wins'] - ($other['shared_wins'][$id] ?? 0);
            $total += $weight * $wins / $games;
            $count += $weight;
        }

        // With narrow filters only a few encounters on this side might have usable rates.
        return $count >= self::MIN_GAMES ? $total / $count : null;
    }
}
