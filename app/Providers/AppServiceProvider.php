<?php

namespace App\Providers;

use App\Auth\ApiKeyGuard;
use App\Http\Controllers\Api\Admin\ImpersonationController;
use App\Models\Api\ApiAccount;
use App\Models\Api\CashierSubscription;
use App\Models\Api\CashierSubscriptionItem;
use App\Services\Api\ApiKeyResolver;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Cashier\Cashier;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $maxExecutionTime = env('PHP_MAX_EXECUTION_TIME', 300);
        $this->app->bind(GlobalDataService::class, function ($app) {
            return new GlobalDataService;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // old.* hosts get the pre-redesign frontend from resources/old (old-design:snapshot).
        // A view it doesn't have falls back to the current one.
        $oldDesign = str_starts_with(request()->getHost(), 'old.') && is_dir(resource_path('old/views'));
        if ($oldDesign) {
            View::getFinder()->prependLocation(resource_path('old/views'));
        }

        if (config('app.env') === 'production') {
            // Links in emails and redirects come from this deploy's APP_URL, never
            // from the request's host. On old.* that's APP_URL's host with old. in front.
            \URL::forceRootUrl($oldDesign ? $this->oldDesignUrl() : config('app.url'));
            \URL::forceScheme('https');

            // Prod's ASSET_URL is www, and module scripts from another origin are blocked
            if ($oldDesign) {
                \URL::useAssetOrigin($this->oldDesignUrl());
            }
        }

        Auth::viaRequest('api_key', fn ($request) => app(ApiKeyGuard::class)($request));

        // Cashier bills API accounts, and its tables live under non-default names
        // so the old API site keeps using `subscriptions` until the cutover.
        Cashier::useCustomerModel(ApiAccount::class);
        Cashier::useSubscriptionModel(CashierSubscription::class);
        Cashier::useSubscriptionItemModel(CashierSubscriptionItem::class);

        // The nav's test-data badge, resolved the same way the quota middleware
        // resolves it. Asking a second source would let the badge disagree with
        // what the API actually serves, and it is the disagreement that misleads.
        // The main site's dark mode setting and toggle, shared with the API section
        View::composer('layouts.api', function ($view) {
            $view->with('darkmode', (bool) app(\App\Services\GlobalDataService::class)->getDarkMode());
            $view->with('isAuthenticated', Auth::check());
        });

        View::composer('api.partials.nav', function ($view) {
            $account = Auth::guard('api_web')->user();

            $view->with(
                'navServesFixtures',
                $account
                    ? (bool) app(ApiKeyResolver::class)->resolveForAccount($account->id)?->servesFixtures()
                    : false
            );

            // Every action taken while swapped in belongs to the customer, so the
            // banner is not decoration — it is the only thing distinguishing this
            // session from theirs.
            $view->with('navImpersonating', session()->has(ImpersonationController::SESSION_KEY));
        });
    }

    // https://www.heroesprofile.com -> https://old.heroesprofile.com
    private function oldDesignUrl(): string
    {
        $url = parse_url(config('app.url'));
        $host = preg_replace('/^www\./', '', $url['host']);

        return $url['scheme'].'://old.'.$host.(isset($url['port']) ? ':'.$url['port'] : '');
    }
}
