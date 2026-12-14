<?php

namespace App\Console\Commands\Concerns;

/** How the parity commands compare two answers: value by value, with rounding and order-only differences told apart */
trait ComparesAnswers
{
    // a rounded value (2 decimals) may land 0.01 apart when sums are added in another order
    private const ROUNDING = 0.0100001;

    private function compare(mixed $old, mixed $new, string $path, array &$differences, bool &$rounding): void
    {
        if (count($differences) >= 50) {
            return;
        }
        if (is_array($old) && is_array($new)) {
            foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $key) {
                if (! array_key_exists($key, $new)) {
                    $differences[] = "{$path}.{$key}: only in old";
                } elseif (! array_key_exists($key, $old)) {
                    $differences[] = "{$path}.{$key}: only in new";
                } else {
                    $this->compare($old[$key], $new[$key], "{$path}.{$key}", $differences, $rounding);
                }
            }

            return;
        }
        if (is_numeric($old) && is_numeric($new)) {
            $gap = abs((float) $old - (float) $new);
            if ($gap == 0) {
                return;
            }
            if ($gap <= self::ROUNDING || $gap <= 1e-9 * max(1, abs((float) $old))) {
                $rounding = true;

                return;
            }
        }
        if ($old !== $new && ! (is_numeric($old) && is_numeric($new) && (float) $old == (float) $new)) {
            $differences[] = "{$path}: old ".json_encode($old).', new '.json_encode($new);
        }
    }

    /** The value with every list sorted, to tell order-only differences from real ones */
    private function canonical(mixed $value): string
    {
        $sort = function ($value) use (&$sort) {
            if (! is_array($value)) {
                return is_float($value) ? round($value, 6) : $value;
            }
            $value = array_map($sort, $value);
            if (array_is_list($value)) {
                usort($value, fn ($a, $b) => strcmp(json_encode($a), json_encode($b)));
            } else {
                ksort($value);
            }

            return $value;
        };

        return json_encode($sort($value));
    }
}
