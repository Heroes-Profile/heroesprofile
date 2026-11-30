<?php

namespace Tests\Feature\Characterization;

/**
 * The old design's contract (php artisan hp:test old): what the old frontend (resources/old, shown as
 * "Classic" to users) reads from each response, recorded once in old-design-baseline/ and then only checked. The status and view must stay the
 * same, and every view variable and JSON key in the baseline must still be there. New keys are fine.
 *
 * The baseline is recorded on develop, the old frontend's own branch, with
 * php artisan hp:test old --update-snapshots. A response with no baseline is new since, so the
 * old frontend can't be reading it.
 */
trait ChecksOldDesignContract
{
    protected function assertOldDesignContract(string $name, array $actual): void
    {
        $path = __DIR__.'/old-design-baseline/'.$this->snapshotFileName($name);
        $contract = [
            'status' => $actual['status'] ?? null,
            'view' => $actual['view'] ?? null,
            'shape' => self::shapeOf(self::contractContent($actual)),
        ];

        if (getenv('UPDATE_SNAPSHOTS')) {
            if (! is_dir(dirname($path))) {
                mkdir(dirname($path));
            }
            file_put_contents($path, json_encode($contract, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        }

        if (! file_exists($path)) {
            $this->addToAssertionCount(1);

            return;
        }

        $baseline = json_decode(file_get_contents($path), true);

        $this->assertSame($baseline['status'], $contract['status'], "{$name}: the status changed");
        $this->assertSame($baseline['view'], $contract['view'], "{$name}: the view changed");
        $this->assertSame([], self::missingKeys($baseline['shape'], $contract['shape']), "{$name}: the old design reads these, and they're gone");
    }

    // The parts the old frontend reads: the view's variables and the JSON. The HTML is the new design's own
    private static function contractContent(array $actual): array
    {
        foreach (['view_data_keys', 'blade_globals_keys'] as $keys) {
            if (isset($actual[$keys])) {
                $actual[$keys] = array_fill_keys($actual[$keys], null);
            }
        }

        return array_diff_key($actual, array_flip(['status', 'content_type', 'view', 'body', 'location']));
    }

    // Keys all the way down, values dropped; a list is one '*' entry with every item's keys merged
    private static function shapeOf(mixed $value): mixed
    {
        if (! is_array($value)) {
            return null;
        }

        if (array_is_list($value)) {
            $merged = null;
            foreach ($value as $item) {
                $merged = self::mergeShapes($merged, self::shapeOf($item));
            }

            return ['*' => $merged];
        }

        return array_map(fn ($item) => self::shapeOf($item), $value);
    }

    private static function mergeShapes(mixed $a, mixed $b): mixed
    {
        if (! is_array($a) || ! is_array($b)) {
            return is_array($a) ? $a : $b;
        }

        foreach ($b as $key => $value) {
            $a[$key] = self::mergeShapes($a[$key] ?? null, $value);
        }

        return $a;
    }

    /** @return array<int, string> the baseline's key paths missing from the response */
    private static function missingKeys(mixed $baseline, mixed $actual, string $path = ''): array
    {
        if (! is_array($baseline) || $baseline === ['*' => null]) {
            return [];
        }

        if (! is_array($actual)) {
            return [$path === '' ? '(everything)' : $path];
        }

        $missing = [];
        foreach ($baseline as $key => $value) {
            $keyPath = $path === '' ? (string) $key : $path.'.'.$key;
            if (! array_key_exists($key, $actual)) {
                $missing[] = $keyPath;

                continue;
            }
            array_push($missing, ...self::missingKeys($value, $actual[$key], $keyPath));
        }

        return $missing;
    }
}
