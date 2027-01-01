<?php

namespace App\Support;

use GdImage;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * A board drawn as pictures for the automatic check, so what its shapes, pins, arrows and text draw together is seen: the whole
 * board, then a close-up of each cluster of them, so nothing small gets lost on a big one. Drawn here and never taken from the
 * browser, which could send another picture. Stat cards are grey boxes, and nothing hides what's under it
 */
class BoardPicture
{
    private const MAX_SIDE = 1568;

    // A small drawing is enlarged, up to this
    private const MAX_ZOOM = 3;

    private const MAX_CLOSE_UPS = 8;

    private const MARGIN = 40;

    // What a drawing can be made of
    private const PIECES = ['note', 'text', 'shape', 'pin'];

    // As tall as a card whose height follows its content is drawn
    private const CARD_HEIGHT = 300;

    private const ROW_HEIGHT = 41;

    // The server's, then a Windows PC's
    private const FONTS = ['/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf', 'C:/Windows/Fonts/arial.ttf'];

    private GdImage $image;

    private float $zoom;

    private array $view;

    private ?string $font;

    private array $widths = [];

    private function __construct(private array $cards, private array $arrows)
    {
        $this->font = collect(self::FONTS)->first(fn ($file) => @is_file($file));
    }

    /**
     * $board: a published board's, as PublishedBoard::copy makes it
     *
     * { pictures: PNGs, none when nothing is drawn on it; left_out: clusters without a close-up }, or null when they can't be drawn
     */
    public static function make(array $board): ?array
    {
        if (! function_exists('imagettftext')) {
            Log::warning('Boards are checked without a picture: PHP has no gd');

            return null;
        }

        try {
            return (new self($board['cards'], $board['arrows']))->pictures();
        } catch (Throwable $e) {
            Log::warning('Board picture failed', ['message' => $e->getMessage()]);

            return null;
        }
    }

    private function pictures(): array
    {
        $cards = [];
        foreach ($this->cards as $card) {
            if ($card['card_type'] !== 'spacer') {
                $cards[$card['id']] = $card + ['box' => $this->box($card)];
            }
        }
        $this->cards = $cards;
        $this->arrows = array_values(array_filter(array_map($this->line(...), $this->arrows)));

        $pieces = [
            ...array_column(array_filter($cards, fn ($card) => in_array($card['card_type'], self::PIECES, true)), 'box'),
            // An arrow between two cards is a workflow's, not a drawing's
            ...array_column(array_filter($this->arrows, fn ($arrow) => $arrow['free']), 'box'),
        ];
        $tables = array_filter($cards, fn ($card) => $card['card_type'] === 'block_table');
        if (! $pieces && ! $tables) {
            return ['pictures' => [], 'left_out' => 0];
        }

        $whole = $this->around([...array_column($cards, 'box'), ...array_column($this->arrows, 'box')]);
        $clusters = array_filter($this->clusters($pieces), fn ($cluster) => $cluster['count'] > 1 && $this->zoomFor($cluster['box']) > $this->zoomFor($whole) * 1.3);
        usort($clusters, fn ($a, $b) => $b['count'] <=> $a['count']);

        return [
            'pictures' => array_map($this->draw(...), [$whole, ...array_column(array_slice($clusters, 0, self::MAX_CLOSE_UPS), 'box')]),
            'left_out' => max(0, count($clusters) - self::MAX_CLOSE_UPS),
        ];
    }

    // Boxes are [left, top, right, bottom]
    private function box(array $card): array
    {
        $height = $card['height'] ?: match ($card['card_type']) {
            'block_table' => count($card['content']['rows'] ?? []) * self::ROW_HEIGHT + 32,
            'pin' => 40,
            default => self::CARD_HEIGHT,
        };

        return [$card['x'], $card['y'], $card['x'] + max(1, $card['width']), $card['y'] + max(1, $height)];
    }

    private function around(array $boxes): array
    {
        return [min(array_column($boxes, 0)), min(array_column($boxes, 1)), max(array_column($boxes, 2)), max(array_column($boxes, 3))];
    }

    /** The pieces near each other: as near as half their own size */
    private function clusters(array $boxes): array
    {
        $near = array_map(function ($box) {
            $gap = min(300, max(20, max($box[2] - $box[0], $box[3] - $box[1]) / 2));

            return [$box[0] - $gap, $box[1] - $gap, $box[2] + $gap, $box[3] + $gap];
        }, $boxes);

        $clusters = [];
        $left = array_fill_keys(array_keys($boxes), true);
        while ($left) {
            $found = [array_key_first($left)];
            unset($left[$found[0]]);
            for ($i = 0; $i < count($found); $i++) {
                $a = $near[$found[$i]];
                foreach (array_keys($left) as $other) {
                    $b = $near[$other];
                    if ($a[0] <= $b[2] && $b[0] <= $a[2] && $a[1] <= $b[3] && $b[1] <= $a[3]) {
                        $found[] = $other;
                        unset($left[$other]);
                    }
                }
            }
            $clusters[] = ['count' => count($found), 'box' => $this->around(array_intersect_key($boxes, array_flip($found)))];
        }

        return $clusters;
    }

    /** An arrow as the points its line goes through, as DashboardArrowEdge draws it; null when its card is gone */
    private function line(array $arrow): ?array
    {
        $ends = [];
        foreach (['source', 'target'] as $key) {
            $end = $arrow[$key];
            if (isset($end['card_id'])) {
                $box = $this->cards[$end['card_id']]['box'] ?? null;
                if (! $box) {
                    return null;
                }
                [$midX, $midY] = [($box[0] + $box[2]) / 2, ($box[1] + $box[3]) / 2];
                $side = $end['side'] ?? 'bottom';
                $ends[] = [...match ($side) {
                    'left' => [$box[0], $midY],
                    'right' => [$box[2], $midY],
                    'top' => [$midX, $box[1]],
                    default => [$midX, $box[3]],
                }, $side];
            } else {
                $ends[] = [(float) ($end['x'] ?? 0), (float) ($end['y'] ?? 0), 'top'];
            }
        }
        [[$x, $y, $side], [$endX, $endY, $endSide]] = $ends;
        $style = ($arrow['style'] ?? []) + config('dashboard.arrows.style');
        $level = in_array($side, ['left', 'right'], true);
        $bend = $style['bend'] ?? null;
        [$midX, $midY] = [($x + $endX) / 2, ($y + $endY) / 2];
        [$throughX, $throughY] = [$midX + ($bend['x'] ?? 0), $midY + ($bend['y'] ?? 0)];

        if ($style['path'] === 'straight') {
            $points = $bend ? [[$x, $y], [$throughX, $throughY], [$endX, $endY]] : [[$x, $y], [$endX, $endY]];
        } elseif ($style['path'] === 'step') {
            $points = $level ? [[$x, $y], [$throughX, $y], [$throughX, $endY], [$endX, $endY]] : [[$x, $y], [$x, $throughY], [$endX, $throughY], [$endX, $endY]];
        } elseif ($bend) {
            [$pullX, $pullY] = [2 * $throughX - $midX, 2 * $throughY - $midY];
            $points = $this->curve([$x, $y], [$x + ($pullX - $x) * 2 / 3, $y + ($pullY - $y) * 2 / 3], [$endX + ($pullX - $endX) * 2 / 3, $endY + ($pullY - $endY) * 2 / 3], [$endX, $endY]);
        } else {
            $points = $this->curve([$x, $y], $this->pull($x, $y, $side, $endX, $endY), $this->pull($endX, $endY, $endSide, $x, $y), [$endX, $endY]);
        }

        return [
            'points' => $points,
            'style' => $style,
            'label' => (string) ($arrow['label'] ?? ''),
            'free' => ! isset($arrow['source']['card_id'], $arrow['target']['card_id']),
            'box' => $this->around(array_map(fn ($point) => [...$point, ...$point], $points)),
        ];
    }

    // Vue Flow's curve: how far it goes straight out of a side first
    private function pull(float $x, float $y, string $side, float $toX, float $toY): array
    {
        $out = fn (float $ahead) => $ahead >= 0 ? $ahead / 2 : 6.25 * sqrt(-$ahead);

        return match ($side) {
            'left' => [$x - $out($x - $toX), $y],
            'right' => [$x + $out($toX - $x), $y],
            'top' => [$x, $y - $out($y - $toY)],
            default => [$x, $y + $out($toY - $y)],
        };
    }

    private function curve(array $a, array $b, array $c, array $d): array
    {
        return array_map(function ($step) use ($a, $b, $c, $d) {
            $t = $step / 24;
            $at = fn ($axis) => (1 - $t) ** 3 * $a[$axis] + 3 * (1 - $t) ** 2 * $t * $b[$axis] + 3 * (1 - $t) * $t ** 2 * $c[$axis] + $t ** 3 * $d[$axis];

            return [$at(0), $at(1)];
        }, range(0, 24));
    }

    private function zoomFor(array $box): float
    {
        return min(self::MAX_ZOOM, self::MAX_SIDE / (max($box[2] - $box[0], $box[3] - $box[1]) + 2 * self::MARGIN));
    }

    /** A part of the board as a PNG */
    private function draw(array $box): string
    {
        $this->zoom = $this->zoomFor($box);
        $this->view = [$box[0] - self::MARGIN, $box[1] - self::MARGIN, $box[2] + self::MARGIN, $box[3] + self::MARGIN];
        $this->widths = [];
        $this->image = imagecreatetruecolor(max(1, (int) round(($this->view[2] - $this->view[0]) * $this->zoom)), max(1, (int) round(($this->view[3] - $this->view[1]) * $this->zoom)));
        imageantialias($this->image, true);
        imagefill($this->image, 0, 0, $this->colour('#141725'));

        // Areas, then cards, then what's drawn on them in the board's order
        $layer = fn ($card) => match (true) {
            in_array($card['card_type'], ['background', 'group'], true) => 0,
            in_array($card['card_type'], self::PIECES, true) => 2,
            default => 1,
        };
        foreach ([0, 1, 2] as $drawn) {
            foreach ($this->cards as $card) {
                if ($layer($card) === $drawn && $this->seen($card['box'])) {
                    $this->card($card);
                }
            }
        }
        foreach ($this->arrows as $arrow) {
            if ($this->seen($arrow['box'])) {
                $this->arrow($arrow);
            }
        }

        ob_start();
        imagepng($this->image);

        return ob_get_clean();
    }

    private function seen(array $box): bool
    {
        return $box[0] <= $this->view[2] && $box[2] >= $this->view[0] && $box[1] <= $this->view[3] && $box[3] >= $this->view[1];
    }

    private function card(array $card): void
    {
        $content = $card['content'] ?? [];
        $box = $card['box'];
        $type = $card['card_type'];
        $opacity = (int) ($card['opacity'] ?? 100);
        $hex = config('dashboard.colors')[$content['color'] ?? ''] ?? '#ffffff';
        $fill = $this->colour($hex, $opacity);
        [$left, $top, $right, $bottom] = $this->onPicture($box);

        if ($type === 'background') {
            imagefilledrectangle($this->image, $left, $top, $right, $bottom, $this->colour('#1b2032'));
        } elseif ($type === 'group') {
            imagerectangle($this->image, $left, $top, $right, $bottom, $fill);
            $this->words($content, [$box[0] + 20, $box[1] + 16, $box[2] - 20, $box[3]], '#ffffff', $opacity);
        } elseif ($type === 'note') {
            imagefilledrectangle($this->image, $left, $top, $right, $bottom, $fill);
            $this->words($content, [$box[0] + 16, $box[1] + 16, $box[2] - 16, $box[3]], $this->textOn($hex), $opacity);
        } elseif ($type === 'text') {
            $this->words($content, [$box[0] + 4, $box[1] + 4, $box[2] - 4, $box[3]], $hex, $opacity);
        } elseif ($type === 'shape') {
            [$midX, $midY] = [intdiv($left + $right, 2), intdiv($top + $bottom, 2)];
            match ($content['shape'] ?? 'rect') {
                'circle' => imagefilledellipse($this->image, $midX, $midY, max(1, $right - $left), max(1, $bottom - $top), $fill),
                'diamond' => imagefilledpolygon($this->image, [$midX, $top, $right, $midY, $midX, $bottom, $left, $midY], $fill),
                default => imagefilledrectangle($this->image, $left, $top, $right, $bottom, $fill),
            };
            $this->words($content, [$box[0] + 16, $box[1] + 16, $box[2] - 16, $box[3]], $this->textOn($hex), $opacity, true);
        } elseif ($type === 'pin') {
            $size = 27 * $this->zoom;
            imagefilledellipse($this->image, (int) ($left + $size / 2), (int) ($top + $size / 2), (int) max(2, $size), (int) max(2, $size), $fill);
            imagefilledpolygon($this->image, [(int) ($left + $size * 0.1), (int) ($top + $size * 0.75), (int) ($left + $size * 0.9), (int) ($top + $size * 0.75), (int) ($left + $size / 2), (int) ($top + $size * 1.33)], $fill);
            $this->words($content, [$box[0] + 47, $box[1] + 5, $box[0] + 2000, $box[1] + 60], '#ffffff', $opacity);
        } else {
            imagefilledrectangle($this->image, $left, $top, $right, $bottom, $this->colour('#2a3042'));
            if ($type === 'block_table') {
                $this->table($content['rows'] ?? [], $box, $opacity);
            } else {
                $titles = config('dashboard.items') + config('dashboard.cards');
                $own = array_filter([$content['title'] ?? null, $content['value'] ?? null, $content['caption'] ?? null, $content['body'] ?? null, $content['text'] ?? null], is_string(...));
                $this->words(['text' => implode("\n", $own) ?: ($titles[$type]['title'] ?? $type)], [$box[0] + 16, $box[1] + 16, $box[2] - 16, $box[3]], '#9aa3b5', $opacity);
            }
        }
    }

    // Its cells can draw something too
    private function table(array $rows, array $box, int $opacity): void
    {
        $columns = max(1, ...array_map('count', $rows ?: [[]]));
        $width = ($box[2] - $box[0] - 32) / $columns;
        foreach (array_values($rows) as $row => $cells) {
            foreach (array_values($cells) as $column => $cell) {
                $left = $box[0] + 16 + $column * $width;
                $top = $box[1] + 16 + $row * self::ROW_HEIGHT;
                $this->words(['text' => (string) $cell, 'size' => 'sm'], [$left + 12, $top + 8, $left + $width, $top + self::ROW_HEIGHT], '#ffffff', $opacity);
            }
        }
    }

    private function arrow(array $arrow): void
    {
        $colour = $this->colour(config('dashboard.colors')[$arrow['style']['color']] ?? '#ffffff');
        $thick = max(1, (int) round((config('dashboard.arrows.widths')[$arrow['style']['width']] ?? 2.5) * $this->zoom));
        $points = array_map(fn ($point) => array_slice($this->onPicture([...$point, ...$point]), 0, 2), $arrow['points']);
        // A wide line isn't antialiased, so gd draws it only without
        imageantialias($this->image, $thick === 1);
        imagesetthickness($this->image, $thick);
        for ($i = 1; $i < count($points); $i++) {
            imageline($this->image, ...$points[$i - 1], ...[...$points[$i], $colour]);
        }
        imagesetthickness($this->image, 1);
        imageantialias($this->image, true);

        if ($arrow['style']['heads'] !== 'none') {
            $this->head($points, $thick, $colour);
        }
        if ($arrow['style']['heads'] === 'both') {
            $this->head(array_reverse($points), $thick, $colour);
        }
        if ($arrow['label'] !== '') {
            [$x, $y] = $arrow['points'][intdiv(count($arrow['points']), 2)];
            $this->words(['text' => $arrow['label'], 'size' => 'sm', 'align' => 'center'], [$x - 200, $y - 10, $x + 200, $y + 60], '#ffffff', 100);
        }
    }

    private function head(array $points, int $thick, int $colour): void
    {
        [$x, $y] = end($points);
        $from = collect(array_reverse($points))->first(fn ($point) => hypot($point[0] - $x, $point[1] - $y) > 2);
        if (! $from) {
            return;
        }
        $angle = atan2($y - $from[1], $x - $from[0]);
        $size = max(4, $thick * 4);
        $corner = fn ($turn) => [(int) ($x - $size * cos($angle + $turn)), (int) ($y - $size * sin($angle + $turn))];
        imagefilledpolygon($this->image, [$x, $y, ...$corner(0.45), ...$corner(-0.45)], $colour);
    }

    /** Text in a box, wrapped and cut off at its bottom as on the board */
    private function words(array $content, array $box, string $hex, int $opacity, bool $middle = false): void
    {
        $text = (string) ($content['text'] ?? '');
        $size = (config('dashboard.text_sizes')[$content['size'] ?? 'md'] ?? 18) * $this->zoom;
        // Too small to read at this zoom, and the text is checked as text too
        if (! $this->font || $size < 5 || trim($text) === '') {
            return;
        }

        [$left, $top, $right, $bottom] = $this->onPicture($box);
        $wide = max(1, $right - $left);
        // A little narrower than the site's font, so as much fits on a line
        $points = $size * 0.68;
        $step = $size * 1.3;
        $lines = [];
        $room = max(1, (int) ceil(($bottom - $top) / $step));
        foreach (preg_split('/\R/u', $text) ?: [] as $paragraph) {
            $line = '';
            $used = 0;
            foreach (preg_split('/(?<= )/u', $paragraph) ?: [] as $word) {
                foreach ($this->width($word, $points) > $wide ? mb_str_split($word) : [$word] as $part) {
                    $width = $this->width($part, $points);
                    if ($line !== '' && $used + $width > $wide) {
                        $lines[] = [$line, $used];
                        [$line, $used] = ['', 0];
                    }
                    $line .= $part;
                    $used += $width;
                }
                if (count($lines) >= $room) {
                    break 2;
                }
            }
            $lines[] = [$line, $used];
            if (count($lines) >= $room) {
                break;
            }
        }

        $colour = $this->colour($hex, $opacity);
        $top += $middle ? max(0, ($bottom - $top - count($lines) * $step) / 2) : 0;
        foreach (array_slice($lines, 0, $room) as $index => [$line, $used]) {
            $x = $left + match ($content['align'] ?? 'left') {
                'center' => max(0, ($wide - $used) / 2),
                'right' => max(0, $wide - $used),
                default => 0,
            };
            foreach (($content['bold'] ?? false) ? [0, 1] : [0] as $shift) {
                imagettftext($this->image, $points, 0, (int) $x + $shift, (int) ($top + $index * $step + $size), $colour, $this->font, $line);
            }
        }
    }

    private function width(string $text, float $points): float
    {
        return $this->widths[$points.$text] ??= (function () use ($text, $points) {
            // Spaces at the end aren't measured
            $box = imagettfbbox($points, 0, $this->font, $text.'.');
            $dot = imagettfbbox($points, 0, $this->font, '.');

            return max(0, $box[2] - $dot[2]);
        })();
    }

    private function onPicture(array $box): array
    {
        return array_map(fn ($value, $side) => (int) round(($value - $this->view[$side % 2]) * $this->zoom), $box, [0, 1, 2, 3]);
    }

    private function colour(string $hex, int $opacity = 100): int
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');

        return imagecolorallocatealpha($this->image, $r, $g, $b, (int) round(127 * (100 - $opacity) / 100));
    }

    // Dark on a light fill, white on a dark one, as DashboardItemNode
    private function textOn(string $hex): string
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');

        return (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255 > 0.55 ? '#0F121D' : '#ffffff';
    }
}
