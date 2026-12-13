<?php

namespace Tests\Unit\Support;

use App\Support\DraftWinModel;
use PHPUnit\Framework\TestCase;

class DraftWinModelTest extends TestCase
{
    // Each hero wins half its games. Only the combination of the two varying
    // heroes carries a signal. The second one is either an ally or an opponent.
    private function games(bool $opponents = false): array
    {
        $games = [];
        for ($i = 0; $i < DraftWinModel::MIN_GAMES; $i++) {
            $a = 1 + $i % 2;
            $b = 3 + intdiv($i, 2) % 2;
            $games[] = (object) [
                'picks' => [$a, $opponents ? $b : 5, 6, $opponents ? 5 : $b, 7, 8, 9, 10, 11, 12],
                'won' => (int) ($a % 2 === $b % 2),
            ];
        }

        return $games;
    }

    public function test_synergy_only_applies_after_both_allies_are_picked(): void
    {
        $model = DraftWinModel::train($this->games());

        $this->assertSame(4000, $model['games']);
        $this->assertSame(range(4, 10), $model['stages']);
        $this->assertGreaterThan(0, $model['weights']['1+3']);
        $this->assertLessThan(0, $model['weights']['1+4']);
        $this->assertArrayNotHasKey('1>3', $model['weights']);
    }

    public function test_counter_weights_are_from_the_lower_hero_ids_perspective(): void
    {
        $model = DraftWinModel::train($this->games(true));

        $this->assertSame(range(2, 10), $model['stages']);
        $this->assertGreaterThan(0, $model['weights']['1>3']);
        $this->assertLessThan(0, $model['weights']['1>4']);
        $this->assertArrayNotHasKey('3>1', $model['weights']);
    }

    public function test_sparse_samples_and_trends_that_reverse_in_newer_games_are_rejected(): void
    {
        $games = $this->games();
        $this->assertSame([], DraftWinModel::train(array_slice($games, 1)));

        foreach (array_slice($games, 0, 1000) as $game) {
            $game->won = 1 - $game->won;
        }
        $this->assertSame([], DraftWinModel::train($games));
    }

    public function test_a_rare_hero_and_its_pairs_are_excluded_from_an_otherwise_supported_model(): void
    {
        $games = $this->games();
        $games[2000]->picks[9] = 90;
        $model = DraftWinModel::train($games);

        $this->assertContains(10, $model['stages']);
        $this->assertArrayNotHasKey(90, $model['weights']);
        $this->assertArrayNotHasKey('1>90', $model['weights']);
        $this->assertArrayNotHasKey('5+90', $model['weights']);
    }
}
