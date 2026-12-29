<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\UploaderToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The uploader's optional Battle.net sign-in, as a desktop app signs in (OAuth for native apps, RFC 8252, with PKCE):
 * the uploader opens /Uploader/SignIn in the player's browser, the site's own Battle.net login runs, and the browser is
 * sent back to the uploader on 127.0.0.1 with a one-time code. The uploader trades the code and its PKCE verifier for
 * a token (uploader/overlay/token). The browser only ever carries the code; the token goes straight to the uploader.
 */
class UploaderSignInController extends Controller
{
    private const CODE_SECONDS = 300;

    private const CODE_CACHE_PREFIX = 'uploader_signin|';

    /** Behind ensureBattlenetAuth: a signed-out visitor logs in first and comes back here. */
    public function start(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'port' => ['required', 'integer', 'min:1024', 'max:65535'],
            // base64url of a SHA-256, as RFC 7636's S256 method sends it
            'challenge' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{43}$/'],
            'state' => ['required', 'string', 'max:100'],
            'device' => ['nullable', 'string', 'max:100'],
        ]);

        $account = Auth::user();
        if (! $account?->battlenet_accounts_id) {
            abort(403);
        }

        $code = Str::random(48);
        Cache::store('database')->put(self::CODE_CACHE_PREFIX.$code, [
            'battlenet_accounts_id' => $account->battlenet_accounts_id,
            'challenge' => $validated['challenge'],
            'device' => $validated['device'] ?? null,
        ], self::CODE_SECONDS);

        return redirect()->away('http://127.0.0.1:'.$validated['port'].'/callback?'.http_build_query([
            'code' => $code,
            'state' => $validated['state'],
        ]));
    }

    /** The code and PKCE verifier from the uploader for its token. Each code works once. */
    public function token(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'size:48'],
            'verifier' => ['required', 'string', 'min:43', 'max:128'],
        ]);

        $pending = Cache::store('database')->pull(self::CODE_CACHE_PREFIX.$validated['code']);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $validated['verifier'], true)), '+/', '-_'), '=');

        if (! is_array($pending) || ! hash_equals($pending['challenge'], $challenge)) {
            return response()->json(['error' => ['code' => 'invalid_code', 'message' => __('That sign-in has expired. Sign in again from the uploader.')]], 400);
        }

        $token = Str::random(64);
        $row = UploaderToken::create([
            'battlenet_accounts_id' => $pending['battlenet_accounts_id'],
            'token_hash' => UploaderToken::hash($token),
            'device_name' => $pending['device'],
            'last_used_at' => now(),
        ]);
        $account = $row->battlenetAccount;

        return response()->json([
            'token' => $token,
            'battletag' => $account->battletag,
            'blizz_id' => $account->blizz_id,
            'region' => $account->region,
        ]);
    }

    /** Signs this uploader out (uploader.token resolved it). */
    public function revoke(Request $request): JsonResponse
    {
        $request->attributes->get('uploader_token')->delete();

        return response()->json(['signed_out' => true]);
    }

    /** The account page's "Sign out" next to one signed-in uploader. Only the logged-in account's own. */
    public function revokeFromAccount(Request $request, int $uploaderTokenID): JsonResponse
    {
        UploaderToken::where('uploader_token_id', $uploaderTokenID)
            ->where('battlenet_accounts_id', Auth::user()->battlenet_accounts_id)
            ->delete();

        return response()->json(['signed_out' => true]);
    }
}
