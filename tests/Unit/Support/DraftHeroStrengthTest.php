<?php

namespace Tests\Unit\Support;

use App\Support\DraftHeroStrength;
use PHPUnit\Framework\TestCase;

class DraftHeroStrengthTest extends TestCase
{
    private function hero(int $games, int $wins, array $allies = [], array $enemies = [], array $sharedWins = []): array
    {
        return ['games' => $games, 'wins' => $wins, 'ally_games' => $allies, 'enemy_games' => $enemies, 'shared_wins' => $sharedWins];
    }

    public function test_weights_by_appearances_and_excludes_shared_results_on_both_sides(): void
    {
        $heroes = [
            1 => $this->hero(100, 55, [2 => 75, 3 => 25], [4 => 100]),
            2 => $this->hero(175, 100, [1 => 75], [], [1 => 40]),
            3 => $this->hero(125, 55, [1 => 25], [], [1 => 15]),
            4 => $this->hero(200, 95, [], [1 => 100], [1 => 45]),
        ];
        // Without hero 1 the allies won 60% and 40% (weighted mean 55%), the opponent 50%.
        $this->assertSame([1 => 50.0], DraftHeroStrength::rates($heroes));

        // The same results with those heroes on opposite sides of the draft.
        $heroes[1] = $this->hero(100, 55, [4 => 100], [2 => 75, 3 => 25]);
        $this->assertSame([1 => 60.0], DraftHeroStrength::rates($heroes));
    }

    public function test_sparse_or_inseparable_lineups_have_no_adjustment(): void
    {
        $heroes = [
            1 => $this->hero(100, 55, [2 => 100], [3 => 100]),
            2 => $this->hero(100, 55, [1 => 100], [], [1 => 55]),
            3 => $this->hero(200, 95, [], [1 => 100], [1 => 45]),
        ];
        $this->assertSame([], DraftHeroStrength::rates($heroes));
        $heroes[2] = $this->hero(199, 105, [1 => 100], [], [1 => 55]);
        $this->assertSame([], DraftHeroStrength::rates($heroes));
        $heroes[2] = $this->hero(200, 105, [1 => 100], [], [1 => 55]);
        $this->assertSame([1 => 55.0], DraftHeroStrength::rates($heroes));
    }

    public function test_player_filters_can_leave_gaps_and_percentages_stay_in_range(): void
    {
        $heroes = [
            1 => $this->hero(100, 90, [2 => 100, 5 => 20], [3 => 100]),
            2 => $this->hero(100, 30),
            3 => $this->hero(100, 70),
            4 => $this->hero(100, 10, [3 => 100], [2 => 100]),
            6 => $this->hero(99, 40, [2 => 200], [3 => 200]),
        ];
        $this->assertSame([1 => 100.0, 4 => 0.0], DraftHeroStrength::rates($heroes));
    }
}
