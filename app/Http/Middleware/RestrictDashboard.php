<?php

namespace App\Http\Middleware;

use App\Support\DataSourceDebug;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Until it opens, production's dashboard is only for config('dashboard.production_players'). Develop and local are open. */
class RestrictDashboard
{
    /** @param  Closure(Request): (Response)  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $players = config('dashboard.production_players');
        if ($players !== null && app()->isProduction() && ! DataSourceDebug::allowed()) {
            $user = Auth::user();
            abort_unless($user && in_array([(int) $user->blizz_id, (int) $user->region], $players, true), 404);
        }

        return $next($request);
    }
}
