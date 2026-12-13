<?php

namespace App\Support;

use Generator;

/**
 * A regularised logistic model for Storm League drafts. A positive margin favours the team
 * that picked first. Switching sides negates every term, so there is no intercept.
 */
final class DraftWinModel
{
    // Ten picks in chronological order, with both ban phases removed.
    private const SIDE = [1, -1, -1, 1, 1, -1, -1, 1, 1, -1];

    public const MIN_GAMES = 5000;

    public const MAX_GAMES = 20000;

    /**
     * One row per complete draft, newest first. Keep the newest fifth out of training.
     * Return only coefficients and supported pick counts, never individual games.
     */
    public static function train(array $games): array
    {
        if (count($games) < self::MIN_GAMES) {
            return [];
        }

        $holdout = intdiv(count($games), 5);
        $training = count($games) - $holdout;
        $columns = [];
        for ($i = $holdout; $i < count($games); $i++) {
            $game = $games[$i];
            // Signed, one-based game numbers. Positive means the term favoured the winner.
            $index = ($i - $holdout + 1) * ($game->won ? 1 : -1);
            foreach (self::terms($game->picks) as [$key, $sign]) {
                $columns[$key][] = $sign * $index;
            }
        }

        // Do not fit a matchup from a handful of appearances.
        foreach ($columns as $key => $matches) {
            if (count($matches) < (is_int($key) ? 100 : 20)) {
                unset($columns[$key]);
            }
        }

        $heroes = self::fit(array_filter($columns, 'is_int', ARRAY_FILTER_USE_KEY), $training);
        $weights = self::fit($columns, $training);
        $stages = self::validate(array_slice($games, 0, $holdout), $heroes, $weights);

        return $stages ? ['games' => $training, 'weights' => $weights, 'stages' => $stages] : [];
    }

    /**
     * A hero, an unordered ally pair (a+b) or a directed counter (a>b, lower ID first).
     * Yield the hero last at each step so validation can score exactly that draft prefix.
     */
    private static function terms(array $picks): Generator
    {
        foreach ($picks as $i => $hero) {
            $side = self::SIDE[$i];
            for ($j = 0; $j < $i; $j++) {
                $other = $picks[$j];
                $low = min($hero, $other);
                $high = max($hero, $other);
                if ($side === self::SIDE[$j]) {
                    yield ["$low+$high", $side];
                } else {
                    yield ["$low>$high", $hero === $low ? $side : -$side];
                }
            }
            yield [(int) $hero, $side, $i + 1];
        }
    }

    /**
     * Coordinate descent on penalised logistic loss. Fit hero strength and pair effects
     * together so a strong hero does not give every ally a bonus. Each feature is +1/-1,
     * so its curvature is bounded by appearances / 4 plus its L2 penalty.
     */
    private static function fit(array $columns, int $games): array
    {
        $margin = array_fill(0, $games + 1, 0.0);
        $weights = [];
        for ($pass = 0; $pass < 4; $pass++) {
            foreach ($columns as $key => $matches) {
                // Prior standard deviations of about 0.16 log odds per hero and 0.06 per pair.
                $penalty = is_int($key) ? 40 : 280;
                $current = $weights[$key] ?? 0;
                $gradient = -$penalty * $current;
                foreach ($matches as $index) {
                    $gradient += ($index > 0 ? 1 : -1) / (1 + exp($margin[abs($index)]));
                }
                $step = $gradient / ($penalty + count($matches) / 4);
                $weights[$key] = $current + $step;
                foreach ($matches as $index) {
                    $margin[abs($index)] += $index > 0 ? $step : -$step;
                }
            }
        }

        return array_map(fn ($weight) => round($weight, 6), $weights);
    }

    /** Only show a stage where the Brier score beats both 50/50 and a hero-only model. */
    private static function validate(array $games, array $heroes, array $weights): array
    {
        $gains = [];
        foreach ($games as $game) {
            $base = $full = 0;
            $hasPair = false;
            foreach (self::terms($game->picks) as $term) {
                [$key, $sign] = $term;
                if (! is_int($key)) {
                    if (isset($weights[$key])) {
                        $full += $sign * $weights[$key];
                        $hasPair = true;
                    }

                    continue;
                }

                if (! isset($weights[$key])) {
                    break;
                }

                $base += $sign * $heroes[$key];
                $full += $sign * $weights[$key];
                if ($hasPair) {
                    $stage = $term[2];
                    $error = (1 / (1 + exp(-$full)) - $game->won) ** 2;
                    $gains[$stage]['even'][] = 0.25 - $error;
                    $gains[$stage]['hero'][] = (1 / (1 + exp(-$base)) - $game->won) ** 2 - $error;
                }
            }
        }

        $stages = [];
        foreach ($gains as $stage => $gain) {
            if (self::improves($gain['even']) && self::improves($gain['hero'])) {
                $stages[] = $stage;
            }
        }

        return $stages;
    }

    // Ignore tiny differences. Require a mean gain of more than two standard errors
    // over the baseline on the same held-out games.
    private static function improves(array $gains): bool
    {
        $n = count($gains);
        if ($n < 500) {
            return false;
        }
        $mean = array_sum($gains) / $n;
        $sum = 0;
        foreach ($gains as $gain) {
            $sum += ($gain - $mean) ** 2;
        }

        return $mean > 2 * sqrt($sum / ($n * ($n - 1)));
    }
}
