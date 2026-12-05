<?php

namespace App\Http\Middleware;

use App\Services\GlobalDataService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetGlobalDataValues
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->shouldSkipGlobalDataWarmup($request)) {
            return $next($request);
        }

        $globalDataService = new GlobalDataService;
        $globalDataService->calculateMaxReplayNumber();
        $globalDataService->getLatestPatch();
        $globalDataService->getLatestGameDate();
        $globalDataService->getHeaderAlert();
        $globalDataService->getSiteNotice();

        return $next($request);
    }

    private function shouldSkipGlobalDataWarmup(Request $request): bool
    {
        // The public API answers from its own caches and must stay cheap — a
        // fixture response is supposed to touch nothing at all. The site's own
        // JSON calls (api/*, polls and the worker included) don't render the
        // page shell these are for; one that needs a value fetches it itself.
        return $request->is(
            'api/*',
            config('api.path').'/*',
            'v1/*',
        );
    }
}
