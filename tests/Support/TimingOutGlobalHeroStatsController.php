<?php

namespace Tests\Support;

use App\Http\Controllers\Global\GlobalHeroStatsController;
use ClickHouseDB\Exception\QueryException;
use Illuminate\Http\Request;

/**
 * Global Hero whose direct answer runs out of time, as a slow query would, so the queue takes it over.
 * The queue worker's run (its own route) and inline runs (async off) answer for real.
 */
class TimingOutGlobalHeroStatsController extends GlobalHeroStatsController
{
    public static bool $timeOut = true;

    public function executeGlobalHeroData(Request $request)
    {
        if (self::$timeOut && getenv('GLOBAL_ASYNC_ENABLED') === 'true' && ! request()->is('api/v1/internal/global/process')) {
            throw new QueryException('Operation timed out', CURLE_OPERATION_TIMEDOUT);
        }

        return parent::executeGlobalHeroData($request);
    }
}
