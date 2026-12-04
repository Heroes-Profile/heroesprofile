<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Api\Admin\ImpersonationController;
use App\Http\Controllers\Controller;
use App\Services\ClientIpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    // Per account whatever the IP, so many addresses can't keep guessing one password
    private const ACCOUNT_MAX_ATTEMPTS = 20;

    private const ACCOUNT_DECAY_SECONDS = 3600;

    public function show(Request $request)
    {
        if (Auth::guard('api_web')->check()) {
            return redirect('/Api/Account');
        }

        return view('api.auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $throttleKey = $this->throttleKey($request, $credentials['email']);
        $accountKey = $this->accountThrottleKey($credentials['email']);

        foreach ([$throttleKey => self::MAX_ATTEMPTS, $accountKey => self::ACCOUNT_MAX_ATTEMPTS] as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ValidationException::withMessages([
                    'email' => __('Too many login attempts. Try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($key)]),
                ]);
            }
        }

        if (! Auth::guard('api_web')->attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);
            RateLimiter::hit($accountKey, self::ACCOUNT_DECAY_SECONDS);

            throw ValidationException::withMessages([
                'email' => __('Those credentials do not match our records.'),
            ]);
        }

        RateLimiter::clear($throttleKey);
        RateLimiter::clear($accountKey);

        // A marker left by an admin who logged out mid-swap must not ride into this login.
        ImpersonationController::forget($request);

        $request->session()->regenerate();

        return redirect()->intended('/Api/Account');
    }

    public function logout(Request $request)
    {
        Auth::guard('api_web')->logout();

        // Logging out ends any impersonation outright; Stop is only for returning from one.
        ImpersonationController::forget($request);

        // Not invalidate() — that would also sign them out of the main site.
        $request->session()->regenerateToken();

        return redirect('/Api');
    }

    private function throttleKey(Request $request, string $email): string
    {
        return 'api-login:'.hash('sha256', mb_strtolower($email).'|'.ClientIpService::getClientIp($request));
    }

    private function accountThrottleKey(string $email): string
    {
        return 'api-login-account:'.hash('sha256', mb_strtolower($email));
    }
}
