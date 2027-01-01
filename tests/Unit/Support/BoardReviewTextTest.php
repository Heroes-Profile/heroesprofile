<?php

namespace Tests\Unit\Support;

use App\Support\BoardReviewText;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;

class BoardReviewTextTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Container::getInstance()->instance('config', new Repository(['dashboard' => require __DIR__.'/../../../config/dashboard.php']));
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);
        parent::tearDown();
    }

    public function test_every_word_and_place_is_in_it(): void
    {
        $card = fn (int $id, string $type, array $content = [], array $filters = []) => ['id' => $id, 'card_type' => $type, 'x' => $id * 10, 'y' => 5, 'width' => 100, 'height' => 50, 'opacity' => 100, 'scale' => 100, 'content' => $content, 'filters' => $filters];
        $text = BoardReviewText::board([
            'name' => 'Mine', 'description' => "Two\nlines", 'tags' => ['fun'], 'hero' => 'Ana', 'players' => ['Pro'],
            'board' => [
                'spots' => [['name' => 'A spot']],
                'instructions' => [['steps' => [['text' => 'A step']]]],
                'cards' => [
                    $card(70, 'shape', ['text' => 'On a shape', 'shape' => 'circle', 'color' => 'teal']),
                    $card(80, 'block_table', ['rows' => [['A cell', '']]]),
                    $card(90, 'block_button', ['text' => 'Go', 'href' => 'https://example.com/a']),
                    $card(91, 'recipe', [], ['recipe' => ['name' => 'A recipe', 'comment' => 'A comment', 'steps' => [['do' => 'math', 'name' => 'A column']]]]),
                ],
                'arrows' => [['source' => ['card_id' => 70], 'target' => ['x' => 3, 'y' => 4], 'label' => 'A label', 'style' => ['color' => 'red']]],
            ],
        ]);

        foreach (['"Two\nlines"', 'Tags: Fun', '"Pro"', 'Links: "https://example.com/a"', '#1 Shape at 700,5, 100 wide, 50 high (teal, circle)', '"On a shape"', '"A cell"', '"A recipe"', '"A comment"', '"A column"', '#1 to the point 3,4 (red): "A label"', '1. "A step"', '"A spot"'] as $part) {
            $this->assertStringContainsString($part, $text);
        }
        preg_match_all('/^===== BOARD \w+ =====$/m', $text, $markers);
        $this->assertCount(1, array_unique($markers[0]));
        $this->assertCount(2, $markers[0]);
    }
}
