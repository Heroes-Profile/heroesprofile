<?php

namespace App\Http\Controllers\Global;

use App\Http\Controllers\Controller;
use App\Support\AnalyticalDb;
use Illuminate\Http\JsonResponse;

class GlobalDebugController extends Controller
{
    public function config(): JsonResponse
    {
        // Decided by this deploy's own configuration, not the request's host, which a
        // caller can influence. The develop deploy runs as production, so its APP_URL
        // is what identifies it.
        $debugAllowed = str_contains((string) config('app.url'), 'develop')
            || str_contains((string) config('app.url'), 'test.heroesprofile')
            || app()->environment(['local', 'development', 'staging']);

        if (! $debugAllowed) {
            abort(404);
        }

        $cloudTasks = config('global.cloud_tasks');
        $sampleWindow = $this->globalDataService->calculateCacheWindow([$this->globalDataService->getLatestPatch()]);

        return response()->json([
            'app_env' => config('app.env'),
            'app_env_runtime' => app()->environment(),
            'app_env_getenv' => getenv('APP_ENV') !== false ? getenv('APP_ENV') : null,
            'queue_connection' => config('queue.default'),
            'cache_driver' => config('cache.default'),
            'global_async_enabled_runtime' => $this->globalDataService->isGlobalAsyncEnabled(),
            'global_async_enabled_config' => (bool) config('global.async_enabled'),
            'global_async_getenv' => getenv('GLOBAL_ASYNC_ENABLED') !== false ? getenv('GLOBAL_ASYNC_ENABLED') : null,
            'global_bypass_cache_runtime' => $this->globalDataService->shouldBypassGlobalCache(),
            'global_bypass_cache_config' => (bool) config('global.bypass_cache'),
            'global_bypass_cache_getenv' => getenv('GLOBAL_BYPASS_CACHE') !== false ? getenv('GLOBAL_BYPASS_CACHE') : null,
            'cache_ttl_seconds_sample' => $sampleWindow->ttl,
            'cache_fresh_seconds_sample' => $sampleWindow->fresh,
            'config_cached' => app()->configurationIsCached(),
            'php_max_execution_time' => ini_get('max_execution_time'),
            'cloud_tasks' => [
                'project_id_set' => ! empty($cloudTasks['project_id']),
                'location' => $cloudTasks['location'],
                'queue' => $cloudTasks['queue'],
                'handler_url_set' => ! empty($cloudTasks['handler_url']),
                'service_account_set' => ! empty($cloudTasks['service_account']),
            ],
            // Which database the global pages read: MySQL globals, or analyticaldb for pages marked ANALYTICALDB_PAGE
            'database' => [
                'mysql' => [
                    'host' => config('database.connections.heroesprofile_globals.host'),
                    'database' => config('database.connections.heroesprofile_globals.database'),
                    'connection' => 'heroesprofile_globals',
                ],
                'analyticaldb' => [
                    'pages' => AnalyticalDb::pagesEnabled(),
                    'host' => config('database.connections.analyticaldb.host'),
                    'database' => config('database.connections.analyticaldb.database'),
                    'username' => config('database.connections.analyticaldb.username'),
                ],
            ],
            'deploy_marker' => 'global-cloud-tasks-v1',
        ]);
    }
}
