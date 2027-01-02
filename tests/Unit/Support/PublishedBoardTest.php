<?php

namespace Tests\Unit\Support;

use App\Support\PublishedBoard;
use PHPUnit\Framework\TestCase;

class PublishedBoardTest extends TestCase
{
    private const FRIEND = ['battletag' => 'Friend', 'blizz_id' => 2, 'region' => 1];

    private function copy(bool $keep): array
    {
        $card = fn (array $filters, ?array $content = null) => ['id' => 1, 'x' => 5, 'filters' => $filters ?: (object) [], 'content' => $content];

        return PublishedBoard::copy(
            ['name' => 'Mine', 'description' => 'About', 'tags' => ['fun'], 'list_cards' => [], 'keep_players' => $keep],
            ['home' => null, 'spots' => [], 'instructions' => [['cards' => [1], 'steps' => [['text' => 'Pick a hero', 'cards' => [1]]]]], 'cards' => [
                $card([], ['player' => self::FRIEND]),
                $card(['players' => [self::FRIEND, ['battletag' => 'Other', 'blizz_id' => 3, 'region' => 1]], 'heroes' => ['Lúcio', 'Nobody'], 'ff_battletag' => 'Hidden', 'ff_blizzid' => 4]),
                $card(['hero' => 'Lúcio', 'game_map' => ['Cursed Hollow'], 'friend' => self::FRIEND, 'recipe' => ['name' => 'Duo', 'compare' => ['who' => 'player', 'player' => self::FRIEND]]]),
                // An esports card's player is flat, and public
                $card(['esport' => 'NGS', 'battletag' => 'Pro', 'blizz_id' => 5]),
                $card(['hero' => 'Ana'], ['text' => 'A note']),
            ], 'arrows' => [['id' => 1, 'label' => 'Then', 'pass' => $keep ? null : 'hero']]],
            ['Ana', 'Lúcio'], ['Cursed Hollow'],
        );
    }

    public function test_players_go_unless_kept(): void
    {
        $copy = $this->copy(false);
        $json = json_encode($copy);
        foreach (['Friend', 'Other', 'Hidden'] as $name) {
            $this->assertStringNotContainsString($name, $json);
        }
        $this->assertSame(['Pro'], $copy['players']);
        $cards = $copy['board']['cards'];
        $this->assertNull($cards[2]['filters']['friend']);
        $this->assertNull($cards[2]['filters']['recipe']['compare']);

        $me = ['battletag' => 'Me', 'blizz_id' => 9, 'region' => 1];
        foreach ([[$me, [$me], $me], [null, [], null]] as [$viewer, $players, $player]) {
            $seen = PublishedBoard::forViewer($copy['board'], $viewer)['cards'];
            $this->assertSame($player, $seen[0]['content']['player']);
            $this->assertSame($players, $seen[1]['filters']['players']);
            $this->assertEquals((object) [], $seen[0]['filters']);
            $this->assertSame('A note', $seen[4]['content']['text']);
        }
        $this->assertSame(['id' => 1, 'x' => 5], array_intersect_key($copy['board']['cards'][0], ['id' => 1, 'x' => 1]));

        $this->assertSame(['Friend', 'Other', 'Hidden', 'Pro'], $this->copy(true)['players']);
    }

    public function test_it_is_found_by_what_is_on_it(): void
    {
        $copy = $this->copy(false);
        $this->assertSame(['Lúcio', 'Ana'], $copy['heroes']);
        $this->assertSame(['Cursed Hollow'], $copy['maps']);
        $this->assertSame('workflow', $copy['style']);
        $this->assertSame('manual', $this->copy(true)['style']);
        $this->assertSame('Pick a hero Duo A note Then', $copy['words']);
    }
}
