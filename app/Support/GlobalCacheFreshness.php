<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * When each global stats result was computed, kept beside it under its own key.
 *
 * Judged against the window at read time rather than fixed when written, so a
 * patch that has just been replaced goes stale straight away.
 */
class GlobalCacheFreshness
{
    public static function key(string $cacheKey): string
    {
        return 'global_computed_at:'.hash('sha256', $cacheKey);
    }

    public static function stamp(string $cacheKey, int $ttl): void
    {
        if ($ttl <= 0) {
            return;
        }

        Cache::store('database')->put(self::key($cacheKey), time(), $ttl);
    }

    /** Computed more than $seconds ago; no stamp counts as old. */
    public static function olderThan(string $cacheKey, int $seconds): bool
    {
        $computedAt = Cache::store('database')->get(self::key($cacheKey));

        return $computedAt === null || time() - (int) $computedAt >= $seconds;
    }

    /** No stamp counts as stale: anything cached before stamps existed. */
    public static function isStale(string $cacheKey, GlobalCacheWindow $window): bool
    {
        if ($window->fresh === null) {
            return false;
        }

        $computedAt = Cache::store('database')->get(self::key($cacheKey));

        return $computedAt === null || time() - (int) $computedAt >= self::freshFor($cacheKey, $window->fresh);
    }

    /**
     * 80-100% of the window, fixed per key. Results computed together would otherwise all go stale at the same
     * minute and be refreshed together again, a burst of jobs at the same time every day.
     */
    private static function freshFor(string $cacheKey, int $fresh): int
    {
        return (int) round($fresh * (0.8 + 0.2 * (crc32($cacheKey) % 1000) / 999));
    }
}
