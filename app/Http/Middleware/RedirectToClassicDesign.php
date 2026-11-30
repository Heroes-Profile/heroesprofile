<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends someone who picked the classic design to the same page on old.heroesprofile.com: the account
 * setting first, then the cookie. Only page loads on www in production (develop and redesign have no old.*
 * host), and only once the old frontend exists.
 */
class RedirectToClassicDesign
{
    // Never redirected: the API and its portal, sign-in and its callbacks, the uploader embed, and the
    // settings page, so the choice can always be changed back here
    private const SKIPPED = [
        'api',
        'authenticate',
        'redirect/authenticate',
        'battlenet',
        'upload/embed',
        'profile/settings',
        'design',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->applies($request) || $this->choice($request) !== 'classic') {
            return $next($request);
        }

        $host = 'old.'.substr($request->getHost(), strlen('www.'));

        return redirect()->away($request->getScheme().'://'.$host.$request->getRequestUri());
    }

    private function applies(Request $request): bool
    {
        if (! $request->isMethod('GET') || $request->expectsJson() || ! app()->environment('production')) {
            return false;
        }

        if (! str_starts_with($request->getHost(), 'www.') || ! is_dir(resource_path('old'))) {
            return false;
        }

        $path = strtolower($request->path());
        foreach (self::SKIPPED as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return false;
            }
        }

        return true;
    }

    private function choice(Request $request): ?string
    {
        $setting = Auth::check() ? Auth::user()->userSettings->firstWhere('setting', 'design') : null;

        return $setting ? $setting->value : $request->cookie('design');
    }
}
