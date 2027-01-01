<?php

namespace App\Http\Middleware;

use App\Models\BattlenetDashboardAccount;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** An account banned from dashboards for breaking the Board Terms: the page says why, and nothing can be saved. */
class RefuseBannedDashboards
{
    /** @param  Closure(Request): (Response)  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $accountId = Auth::user()?->battlenet_accounts_id;
        $account = $accountId ? BattlenetDashboardAccount::forAccount($accountId) : null;
        if (! $account?->banned_at) {
            return $next($request);
        }

        $message = 'Your account is banned from dashboards for breaking the Board Terms.';

        return $request->is('api/*')
            ? response()->json(['status' => 'banned', 'message' => $message], 403)
            : response()->view('errors.403', ['errorTitle' => 'Banned from Dashboards', 'message' => $message, 'ban_reason' => $account->ban_reason, 'banned_date' => $account->banned_at], 403);
    }
}
