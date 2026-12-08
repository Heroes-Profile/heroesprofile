<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

// test.heroesprofile.com only (test branch): the whole site is for one Battle.net account
class RestrictTestSiteToOwner
{
    private const OWNER_BLIZZ_ID = 67280;

    private const OWNER_REGION = 1;

    private const LOGIN_PATHS = [
        'authenticate/battlenet',
        'redirect/authenticate/battlenet',
        'authenticate/battlenet/success',
        'authenticate/battlenet/failed',
        'battlenet/logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (in_array(strtolower($request->path()), self::LOGIN_PATHS, true)) {
            return $next($request);
        }

        $user = Auth::user();

        if (! $user) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return redirect()->guest('/Authenticate/Battlenet');
        }

        if ((int) $user->blizz_id !== self::OWNER_BLIZZ_ID || (int) $user->region !== self::OWNER_REGION) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Forbidden.'], 403);
            }

            return response()->view('errors.403', ['message' => 'This test site is private.'], 403);
        }

        return $next($request);
    }
}
