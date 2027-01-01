<?php

namespace Tests\Unit;

use App\Support\BoardPicture;
use Tests\TestCase;

/** A board drawn for its automatic check: the whole of it, and close-ups of what's drawn on it */
class BoardPictureTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! function_exists('imagettftext')) {
            $this->markTestSkipped('PHP has no gd here.');
        }
    }

    private function card(int $id, string $type, int $x, int $y, int $width, ?int $height, array $content = []): array
    {
        return ['id' => $id, 'card_type' => $type, 'x' => $x, 'y' => $y, 'width' => $width, 'height' => $height, 'opacity' => 100, 'content' => $content];
    }

    private function colours(string $png): array
    {
        $image = imagecreatefromstring($png);
        $found = [];
        for ($x = 0; $x < imagesx($image); $x += 2) {
            for ($y = 0; $y < imagesy($image); $y += 2) {
                $found[sprintf('#%06x', imagecolorat($image, $x, $y))] = true;
            }
        }

        return array_keys($found);
    }

    public function test_cards_alone_have_no_picture(): void
    {
        $this->assertSame(['pictures' => [], 'left_out' => 0], BoardPicture::make(['cards' => [$this->card(1, 'hero_win_rate', 0, 0, 400, null)], 'arrows' => []]));
    }

    public function test_a_small_drawing_far_away_gets_a_close_up(): void
    {
        $cards = [
            $this->card(1, 'background', -5000, -5000, 20000, 9000, ['look' => 'page']),
            $this->card(2, 'hero_win_rate', 0, 0, 400, null),
            $this->card(3, 'shape', 14000, 3000, 30, 30, ['shape' => 'circle', 'color' => 'lred']),
            $this->card(4, 'shape', 14035, 3000, 30, 30, ['shape' => 'diamond', 'color' => 'green']),
        ];
        $made = BoardPicture::make(['cards' => $cards, 'arrows' => []]);

        $this->assertCount(2, $made['pictures']);
        $this->assertContains('#e44a23', $this->colours($made['pictures'][1]));
        $this->assertContains('#22c55e', $this->colours($made['pictures'][1]));
        foreach ($made['pictures'] as $picture) {
            [$width, $height] = getimagesizefromstring($picture);
            $this->assertLessThanOrEqual(1570, max($width, $height));
        }
    }

    public function test_arrows_between_points_are_drawn(): void
    {
        $arrow = fn ($from, $to) => ['source' => ['x' => $from[0], 'y' => $from[1]], 'target' => ['x' => $to[0], 'y' => $to[1]], 'label' => null, 'style' => ['path' => 'straight', 'color' => 'purple', 'width' => 'lg', 'heads' => 'none']];
        // One of them to a card that's gone
        $gone = ['source' => ['card_id' => 99, 'side' => 'top']] + $arrow([0, 0], [5, 5]);
        $made = BoardPicture::make(['cards' => [], 'arrows' => [$arrow([0, 0], [200, 200]), $arrow([200, 0], [0, 200]), $gone]]);

        $this->assertCount(1, $made['pictures']);
        $this->assertContains('#a855f7', $this->colours($made['pictures'][0]));
    }

    public function test_only_so_many_close_ups(): void
    {
        $cards = [];
        for ($i = 0; $i < 20; $i++) {
            $cards[] = $this->card($i, 'shape', intdiv($i, 2) * 5000 + ($i % 2) * 40, 0, 30, 30, ['color' => 'teal']);
        }
        $made = BoardPicture::make(['cards' => $cards, 'arrows' => []]);

        $this->assertCount(9, $made['pictures']);
        $this->assertSame(2, $made['left_out']);
    }
}
