<?php

namespace App\Http\Middleware;

use App\Support\DataSourceDebug;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** X-Data-Source: the databases this call queried, read by the debug box (develop, test and local only) */
class AddDataSourceHeader
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (DataSourceDebug::allowed()) {
            $response->headers->set('X-Data-Source', DataSourceDebug::summary());
        }

        return $response;
    }
}
