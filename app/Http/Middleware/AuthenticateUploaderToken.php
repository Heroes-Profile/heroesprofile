<?php

namespace App\Http\Middleware;

use App\Models\UploaderToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A signed-in uploader's token (UploaderSignInController): its row and account go on the request. */
class AuthenticateUploaderToken
{
    // last_used_at is only rewritten this often, not on every draft step
    private const TOUCH_SECONDS = 3600;

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        $row = $token ? UploaderToken::with('battlenetAccount')->where('token_hash', UploaderToken::hash($token))->first() : null;

        if (! $row || ! $row->battlenetAccount) {
            return response()->json(['error' => ['code' => 'signed_out', 'message' => __('Sign in again from the uploader.')]], 401);
        }

        if (! $row->last_used_at || $row->last_used_at->diffInSeconds(now()) > self::TOUCH_SECONDS) {
            $row->forceFill(['last_used_at' => now()])->save();
        }

        $request->attributes->set('uploader_token', $row);
        $request->attributes->set('uploader_account', $row->battlenetAccount);

        return $next($request);
    }
}
