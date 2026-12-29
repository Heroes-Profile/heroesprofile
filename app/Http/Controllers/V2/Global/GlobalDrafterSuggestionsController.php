<?php

namespace App\Http\Controllers\V2\Global;

use App\Http\Controllers\Global\Concerns\HandlesAsyncGlobalQueries;
use App\Http\Controllers\Global\GlobalDrafterController;
use App\Http\Controllers\Global\GlobalHeroStatsController;
use App\Http\Controllers\Global\GlobalsInputValidationController;
use App\Models\SeasonGameVersion;
use App\Services\GlobalQueryService;
use App\Services\HeroPlaystyles;
use App\Support\AnalyticalDb;
use App\Support\DraftAdvice;
use App\Support\DraftSuggestions;
use App\Support\GlobalCacheFreshness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

/**
 * The Drafter's suggestions for one step, worked out here instead of in the page so the uploader's overlay gets
 * the same answer (DraftSuggestions). A request per step, so the three datasets behind it are kept for their cache
 * window rather than read from analyticaldb each time. A dataset that isn't ready answers 202 with its job; ask
 * again once it's done.
 */
class GlobalDrafterSuggestionsController extends GlobalsInputValidationController
{
    use HandlesAsyncGlobalQueries;

    // How long a dataset may take here before the queue takes it over, as HandlesAsyncGlobalQueries does
    private const DATASET_DIRECT_SECONDS = 10;

    public const FILTERS = [
        'timeframe_type', 'timeframe', 'region', 'hero_level', 'game_type', 'game_map',
        'league_tier', 'hero_league_tier', 'role_league_tier', 'map_league_tier',
    ];

    public function getSuggestions(Request $request)
    {
        $validator = Validator::make($request->all(), $this->globalsValidationRules($request['timeframe_type'], $request['timeframe']) + [
            'first' => 'nullable|in:team1,team2',
            'draft' => 'nullable|array|max:16',
            'draft.*' => 'string|max:40',
        ]);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $filters = [];
        foreach (self::FILTERS as $key) {
            $filters[$key] = $request->input($key);
        }

        return $this->suggestionsResponse($filters, $request['first'] === 'team2', $request->input('draft', []));
    }

    /** The step's suggestions for these filters, or the 202 of a dataset still being worked out. */
    public function suggestionsResponse(array $filters, bool $enemyFirst, array $draft): JsonResponse
    {
        $data = $this->datasets($filters);

        return $data instanceof JsonResponse ? $data : response()->json($this->suggestions($data, $enemyFirst, $draft)->toArray());
    }

    /** The uploader's Draft tab: the same suggestions with what it says beside them (DraftAdvice), or a dataset's 202. */
    public function adviceResponse(array $filters, bool $enemyFirst, array $draft, HeroPlaystyles $playstyles): JsonResponse
    {
        $data = $this->datasets($filters, advice: true);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        return response()->json((new DraftAdvice(
            $this->suggestions($data, $enemyFirst, $draft),
            $this->globalDataService->getHeroes(),
            $data['stats']['data'] ?? [],
            $data['strength'],
            $data['matchups'],
            $playstyles->all(),
        ))->toArray());
    }

    private function suggestions(array $data, bool $enemyFirst, array $draft): DraftSuggestions
    {
        return new DraftSuggestions(
            $this->globalDataService->getHeroes(),
            $data['stats']['data'] ?? [],
            $data['order'],
            $data['compositions'],
            $enemyFirst,
            array_values(array_filter($draft, 'is_string')),
        );
    }

    /** Everything the suggestions are made from, by name, or the 202 of the first one still being worked out. */
    private function datasets(array $filters, bool $advice = false): array|JsonResponse
    {
        $gameVersion = $this->globalDataService->getTimeframeFilterValues($filters['timeframe_type'], $filters['timeframe']);
        $gameVersionIDs = SeasonGameVersion::whereIn('game_version', $gameVersion)->pluck('id')->toArray();

        // The parameters each page sends, so the cache keys match theirs
        $heroParameters = $filters + ['statfilter' => 'win_rate', 'role' => null, 'hero' => null, 'mirror' => 0, 'groupsize' => []];
        $compositionParameters = $filters + ['mirror' => 0];

        $datasets = [
            'stats' => [GlobalHeroStatsController::class, 'executeGlobalHeroData', $heroParameters,
                $this->globalCacheKey('GlobalHeroStats', $gameVersionIDs, $heroParameters, GlobalHeroStatsController::HERO_STATS_CACHE_VERSION)],
            'order' => [GlobalDrafterController::class, 'executeDraftOrderData', $filters,
                $this->globalCacheKey('DrafterDraftOrder', $gameVersionIDs, $filters, GlobalDrafterController::DRAFT_ORDER_CACHE_VERSION)],
            'compositions' => [GlobalDrafterController::class, 'executeCompositionData', $compositionParameters,
                $this->globalCacheKey('DrafterComposition', $gameVersionIDs, $compositionParameters, GlobalDrafterController::COMPOSITION_CACHE_VERSION)],
        ];
        if ($advice) {
            $everyMap = ['game_map' => null] + $filters;
            $datasets['strength'] = [GlobalDrafterController::class, 'executeHeroStrength', $filters,
                $this->globalCacheKey('DrafterHeroStrength', $gameVersionIDs, $filters, GlobalDrafterController::HERO_STRENGTH_CACHE_VERSION)];
            $datasets['matchups'] = [GlobalDrafterController::class, 'executeMatchups', $everyMap,
                $this->globalCacheKey('DrafterMatchups', $gameVersionIDs, $everyMap, GlobalDrafterController::MATCHUPS_CACHE_VERSION)];
        }

        $data = [];
        foreach ($datasets as $name => [$class, $method, $parameters, $cacheKey]) {
            $result = $this->dataset('analyticaldb|'.$cacheKey, $gameVersion, $class, $method, $parameters);
            if ($result instanceof JsonResponse) {
                return $result;
            }
            $data[$name] = json_decode(json_encode($result), true) ?: [];
        }

        return $data;
    }

    /**
     * One dataset: from the cache, or worked out now and kept for its window. Past DATASET_DIRECT_SECONDS it goes to
     * the queue and the job's 202 comes back instead. The key is the one a slow answer of the page's own request is
     * cached under, so either fills it for the other.
     */
    private function dataset(string $cacheKey, array $gameVersion, string $class, string $method, array $parameters): mixed
    {
        $caching = ! $this->globalDataService->shouldBypassGlobalCache() && $this->globalDataService->usesProductionCaching();
        $queued = $this->globalDataService->isGlobalAsyncEnabled();
        $cache = Cache::store('database');

        if ($caching && ($cached = $cache->get($cacheKey)) !== null) {
            return $cached;
        }

        $window = $this->globalDataService->calculateCacheWindow($gameVersion);

        if ($queued && app(GlobalQueryService::class)->isTooLarge($cacheKey)) {
            return app(GlobalQueryService::class)->handle($cacheKey, $class, $method, $parameters, $window->ttl);
        }

        try {
            $data = AnalyticalDb::withTimeLimit($queued ? self::DATASET_DIRECT_SECONDS : 30,
                fn () => app($class)->{$method}(new Request($parameters)), timeoutExpected: $queued);
        } catch (\Throwable $e) {
            if (! $queued || ! AnalyticalDb::isTimeout($e)) {
                throw $e;
            }

            return app(GlobalQueryService::class)->handle($cacheKey, $class, $method, $parameters, $window->ttl);
        }

        if ($caching) {
            $cache->put($cacheKey, $data, $window->ttl);
            GlobalCacheFreshness::stamp($cacheKey, $window->ttl);
        }

        return $data;
    }
}
