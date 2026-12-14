<?php

namespace App\Http\Controllers\Global\Concerns;

use App\Services\GlobalQueryService;
use App\Support\AnalyticalDb;
use App\Support\DataSourceDebug;
use App\Support\GlobalCacheFreshness;
use App\Support\GlobalCacheKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

trait HandlesAsyncGlobalQueries
{
    // How long an analyticaldb page's answer may take before the queue takes it over
    private const DIRECT_SECONDS = 10;

    // A queued answer served from the cache is computed again for the next visitor once it's this old
    private const REFRESH_AFTER_SECONDS = 15 * 60;

    protected function asyncGlobalResponse(
        Request $request,
        string $cacheKey,
        array $gameVersion,
        string $executeMethod
    ): JsonResponse|array {
        // Controllers reading analyticaldb (ANALYTICALDB_PAGE) answer directly; every other page keeps its MySQL cache and queue
        if (defined(static::class.'::ANALYTICALDB_PAGE')) {
            return $this->analyticalDbResponse($request, $cacheKey, $gameVersion, $executeMethod);
        }

        $bypassCache = $this->globalDataService->shouldBypassGlobalCache();
        $cache = Cache::store('database');

        if ($request->boolean('group_by_map') && $request->attributes->get(GlobalQueryService::GROUP_BY_MAP_ALLOWED)) {
            return $this->groupedByMapResponse($request, $cacheKey, $gameVersion, $executeMethod);
        }

        if ($bypassCache || ! $this->globalDataService->usesProductionCaching()) {
            $cache->forget($cacheKey);
        }

        $window = $this->globalDataService->calculateCacheWindow($gameVersion);
        $cacheTtlSeconds = $window->ttl;

        if (! $bypassCache) {
            $cached = $cache->get($cacheKey);
            if ($cached !== null) {
                if (! $this->globalDataService->isGlobalAsyncEnabled() || ! GlobalCacheFreshness::isStale($cacheKey, $window)) {
                    return $this->jsonCacheHitResponse($cached);
                }

                app(GlobalQueryService::class)->dispatchIfNotPending(
                    $cacheKey,
                    static::class,
                    $executeMethod,
                    $request->all(),
                    $cacheTtlSeconds
                );

                return $this->jsonCacheHitResponse($cached, 'stale');
            }
        }

        if (! $this->globalDataService->isGlobalAsyncEnabled()) {
            $data = app(static::class)->{$executeMethod}($request);

            if (! $bypassCache) {
                $cache->put($cacheKey, $data, $cacheTtlSeconds);
                GlobalCacheFreshness::stamp($cacheKey, $cacheTtlSeconds);
            }

            $response = response()->json($data)
                ->header('X-Global-Async-Mode', 'sync');

            if ($bypassCache) {
                $response->header('X-Global-Cache-Bypass', 'true');
            }

            return $response;
        }

        return app(GlobalQueryService::class)->handle(
            $cacheKey,
            static::class,
            $executeMethod,
            $request->all(),
            $cacheTtlSeconds
        );
    }

    /**
     * An analyticaldb page's answer, straight from analyticaldb and uncached. A query still running after
     * DIRECT_SECONDS goes to the queue instead, where it runs as the queue user (AnalyticalDb::QUEUE_SECONDS) and its result is cached:
     * the caller gets the usual 202 and job, and later requests get that result until its window ends.
     * Cached under its own key prefix, so no answer cached from the old MySQL tables is ever served.
     */
    private function analyticalDbResponse(Request $request, string $cacheKey, array $gameVersion, string $executeMethod): JsonResponse
    {
        if ($request->boolean('group_by_map') && $request->attributes->get(GlobalQueryService::GROUP_BY_MAP_ALLOWED)) {
            return $this->analyticalDbGroupedResponse($request, $executeMethod);
        }

        $queued = $this->globalDataService->isGlobalAsyncEnabled();
        $fallbackKey = 'analyticaldb|'.$cacheKey;

        if ($queued && ($cached = Cache::store('database')->get($fallbackKey)) !== null) {
            // Served from the cache; a timeframe still getting games is computed again in the background, and the page
            // offers a reload once it's done. Closed patches keep theirs
            $window = $this->globalDataService->calculateCacheWindow($gameVersion);
            if ($window->fresh !== null && GlobalCacheFreshness::olderThan($fallbackKey, self::REFRESH_AFTER_SECONDS)) {
                $jobId = app(GlobalQueryService::class)->dispatchIfNotPending($fallbackKey, static::class, $executeMethod, $request->all(), $window->ttl);
                $response = $this->jsonCacheHitResponse($cached, 'stale');

                return $jobId !== null ? $response->header('X-Global-Refresh-Job', $jobId) : $response;
            }

            return $this->jsonCacheHitResponse($cached);
        }

        // An API call stopped as too large in the last 24 hours: refused without running it again
        if ($queued && app(GlobalQueryService::class)->isTooLarge($fallbackKey)) {
            return app(GlobalQueryService::class)->handle($fallbackKey, static::class, $executeMethod, $request->all(),
                $this->globalDataService->calculateCacheWindow($gameVersion)->ttl);
        }

        try {
            $data = AnalyticalDb::withTimeLimit($queued ? self::DIRECT_SECONDS : 30,
                fn () => app(static::class)->{$executeMethod}($request), timeoutExpected: $queued);
        } catch (\Throwable $e) {
            if (! $queued || ! AnalyticalDb::isTimeout($e)) {
                throw $e;
            }

            return app(GlobalQueryService::class)->handle($fallbackKey, static::class, $executeMethod, $request->all(),
                $this->globalDataService->calculateCacheWindow($gameVersion)->ttl);
        }

        return response()->json($data)
            ->header('X-Global-Async-Mode', 'analyticaldb')
            ->withHeaders(DataSourceDebug::allowed() ? ['X-Global-Data-Source' => AnalyticalDb::sourceLabel()] : []);
    }

    /**
     * The API's group_by_map from analyticaldb, answered directly and uncached: six months of every map
     * takes a few seconds, so it never goes to the queue. Past 30 s it's refused, not remembered.
     */
    private function analyticalDbGroupedResponse(Request $request, string $executeMethod): JsonResponse
    {
        try {
            $data = AnalyticalDb::withTimeLimit(30, fn () => $this->analyticalDbByMap($request, $executeMethod));
        } catch (\Throwable $e) {
            if (! AnalyticalDb::isTimeout($e)) {
                throw $e;
            }

            return response()->json([
                'error' => ['code' => 'query_too_large', 'message' => __(GlobalQueryService::TOO_LARGE_MESSAGE)],
            ], 422);
        }

        return response()->json($data)
            ->header('X-Global-Async-Mode', 'analyticaldb')
            ->withHeaders(DataSourceDebug::allowed() ? ['X-Global-Data-Source' => AnalyticalDb::sourceLabel()] : []);
    }

    /** One answer per playable map, keyed by map name, as the queued batch gives */
    private function analyticalDbByMap(Request $request, string $executeMethod): array
    {
        $parameters = $request->all();
        unset($parameters['group_by_map']);
        $handler = app(static::class);
        $results = [];
        foreach ($this->globalDataService->getMaps() as $map) {
            $results[$map->name] = $handler->{$executeMethod}(new Request(array_merge($parameters, ['game_map' => [$map->name]])));
        }

        return $results;
    }

    /**
     * What the API endpoint would answer from cache, or null. Never runs the query;
     * a stale hit is returned and queued for refresh like `asyncGlobalResponse()` does.
     * `$queueOnMiss` also queues the query when nothing is cached yet.
     *
     * @param  array<string, mixed>  $parameters
     */
    protected function cachedGlobalResult(string $cacheKey, array $gameVersion, string $executeMethod, array $parameters, bool $queueOnMiss = false): mixed
    {
        if ($this->globalDataService->shouldBypassGlobalCache() || ! $this->globalDataService->usesProductionCaching()) {
            return null;
        }

        $cached = Cache::store('database')->get($cacheKey);

        if ($cached === null) {
            if ($queueOnMiss && $this->globalDataService->isGlobalAsyncEnabled()) {
                app(GlobalQueryService::class)->dispatchIfNotPending(
                    $cacheKey,
                    static::class,
                    $executeMethod,
                    $parameters,
                    $this->globalDataService->calculateCacheWindow($gameVersion)->ttl
                );
            }

            return null;
        }

        $window = $this->globalDataService->calculateCacheWindow($gameVersion);

        if ($this->globalDataService->isGlobalAsyncEnabled() && GlobalCacheFreshness::isStale($cacheKey, $window)) {
            app(GlobalQueryService::class)->dispatchIfNotPending(
                $cacheKey,
                static::class,
                $executeMethod,
                $parameters,
                $window->ttl
            );
        }

        return $cached;
    }

    /**
     * The same query once per playable map, keyed by map name.
     *
     * Runs no query of its own. Each child is the caller's request with `game_map`
     * pinned to one map and `group_by_map` dropped — which is byte-for-byte the
     * request a caller filtering to that single map would send, so it lands on that
     * exact cache key. A map the site has already drawn for these filters therefore
     * costs this nothing, and the reverse holds too.
     *
     * The old API answered this with one query grouped by `game_map`, guarded by a
     * 600-second time limit and silently disabled on `major` timeframes because a
     * whole patch was too much for it. Neither guard is here: nineteen cached
     * lookups are not one enormous GROUP BY. If a full patch does turn out to hurt,
     * the narrow fix is to refuse `major` in `GlobalStatsController` rather than to
     * quietly answer a different question, which is what the old one did.
     */
    private function groupedByMapResponse(
        Request $request,
        string $cacheKey,
        array $gameVersion,
        string $executeMethod
    ): JsonResponse|array {
        $parameters = $request->all();
        unset($parameters['group_by_map']);

        $children = [];

        foreach ($this->globalDataService->getMaps() as $map) {
            $childParameters = array_merge($parameters, ['game_map' => [$map->name]]);

            $children[$map->name] = [
                'cache_key' => GlobalCacheKey::withParameters($cacheKey, $childParameters),
                'request' => $childParameters,
            ];
        }

        return app(GlobalQueryService::class)->dispatchBatch(
            $cacheKey,
            $children,
            static::class,
            $executeMethod,
            $this->globalDataService->calculateCacheWindow($gameVersion),
        );
    }

    protected function jsonCacheHitResponse(mixed $data, string $status = 'fresh'): JsonResponse
    {
        return response()->json($data)
            ->header('X-Global-Cache-Status', $status)
            ->header('X-Global-Async-Mode', 'cache-hit');
    }

    /**
     * The cache key for one global query. See `GlobalCacheKey` for why the
     * parameters are normalised rather than hashed as they arrived.
     *
     * @param  array<int, int|string>  $gameVersionIds
     * @param  array<string, mixed>  $parameters  Usually `$request->all()`.
     */
    protected function globalCacheKey(string $prefix, array $gameVersionIds, array $parameters, int $version = 1): string
    {
        return GlobalCacheKey::for($prefix, $gameVersionIds, $parameters, $version);
    }
}
