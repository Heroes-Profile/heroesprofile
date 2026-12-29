<?php

namespace App\Support;

/**
 * How much better or worse each hero does with another on its team, or against it, than the two heroes' own win
 * rates say, in percentage points. Few games together pull it towards nothing.
 */
final class DraftMatchups
{
    // Games of "no effect" added to each pair: real pairs differ by about 2 points, so 600 games weigh as much as that
    private const PRIOR_GAMES = 600;

    // Smaller effects aren't kept
    private const SMALLEST = 0.5;

    /**
     * @param  iterable<object{hero: int, other_hero: int, ally: int, games: int, wins: int}>  $rows
     * @return array{ally: array<int, array<int, float>>, enemy: array<int, array<int, float>>} hero => other hero => points
     */
    public static function effects(iterable $rows): array
    {
        $rows = collect($rows)->filter(fn ($row) => $row->games > 0);

        // Each hero's own win rate: every game of theirs is in here once per ally
        $rates = $rows->filter(fn ($row) => (int) $row->ally === 1)->groupBy('hero')
            ->map(fn ($pairs) => $pairs->sum('wins') / $pairs->sum('games'))->all();

        $effects = ['ally' => [], 'enemy' => []];
        foreach ($rows as $row) {
            if (! isset($rates[$row->hero], $rates[$row->other_hero])) {
                continue;
            }
            $ally = (int) $row->ally === 1;
            $expected = $rates[$row->hero] + ($ally ? 1 : -1) * ($rates[$row->other_hero] - 0.5);
            $points = round(100 * ($row->wins / $row->games - $expected) * $row->games / ($row->games + self::PRIOR_GAMES), 1);
            if (abs($points) >= self::SMALLEST) {
                $effects[$ally ? 'ally' : 'enemy'][(int) $row->hero][(int) $row->other_hero] = $points;
            }
        }

        return $effects;
    }
}
