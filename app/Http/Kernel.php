<?php

namespace App\Http;

use App\Http\Middleware\AddDataSourceHeader;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\AuthenticateTwitchUploaderKey;
use App\Http\Middleware\AuthenticateUploaderToken;
use App\Http\Middleware\BlockBannedIPs;
use App\Http\Middleware\BlockSuspendedApiAccount;
use App\Http\Middleware\CheckIfPatreonSupporter;
use App\Http\Middleware\CheckIfPrivateProfileData;
use App\Http\Middleware\CheckIfPrivateProfilePage;
use App\Http\Middleware\CommunitySupportRedirect;
use App\Http\Middleware\ConvertResponseToCsv;
use App\Http\Middleware\EncryptCookies;
use App\Http\Middleware\EnforceApiQuota;
use App\Http\Middleware\EnsureApiAccountAuthenticated;
use App\Http\Middleware\EnsureApiAdmin;
use App\Http\Middleware\EnsureBattlenetAuthenticated;
use App\Http\Middleware\LocalizeApiResponse;
use App\Http\Middleware\LocalizeGameStrings;
use App\Http\Middleware\LogApiRequest;
use App\Http\Middleware\LogInvalidApiInput;
use App\Http\Middleware\LogIPAndUserAgent;
use App\Http\Middleware\PoisonApiResponse;
use App\Http\Middleware\PreventRequestsDuringMaintenance;
use App\Http\Middleware\RedirectIfAuthenticated;
use App\Http\Middleware\RedirectToClassicDesign;
use App\Http\Middleware\RefuseBannedDashboards;
use App\Http\Middleware\RememberViewedPlayer;
use App\Http\Middleware\RequireApiAdmin;
use App\Http\Middleware\RequireApiProjectDetails;
use App\Http\Middleware\RequireApiTermsAcceptance;
use App\Http\Middleware\RequireNgsAccess;
use App\Http\Middleware\RequireWebsiteAuthForAll;
use App\Http\Middleware\ResolveApiKey;
use App\Http\Middleware\RestrictCustomGames;
use App\Http\Middleware\RestrictDashboard;
use App\Http\Middleware\ServeApiFixtures;
use App\Http\Middleware\SetApiLocale;
use App\Http\Middleware\SetGlobalDataValues;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\ThrottleNonApiRequests;
use App\Http\Middleware\ThrottleOldReplayRequests;
use App\Http\Middleware\TrackSlowRequests;
use App\Http\Middleware\TrimSitePagination;
use App\Http\Middleware\TrimStrings;
use App\Http\Middleware\TrustProxies;
use App\Http\Middleware\ValidateApiPostOrigin;
use App\Http\Middleware\ValidateNgsUpload;
use App\Http\Middleware\ValidateSignature;
use App\Http\Middleware\VerifyCloudTasksRequest;
use App\Http\Middleware\VerifyCsrfToken;
use App\Http\Middleware\VerifyStripeWebhookSecretConfigured;
use App\Http\Middleware\VerifyTwitchExtensionJwt;
use App\Http\Middleware\VerifyUploaderSignature;
use Illuminate\Auth\Middleware\AuthenticateWithBasicAuth;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks;
use Illuminate\Foundation\Http\Middleware\ValidatePostSize;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Middleware\SetCacheHeaders;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class Kernel extends HttpKernel
{
    /**
     * The application's global HTTP middleware stack.
     *
     * These middleware are run during every request to your application.
     *
     * @var array<int, class-string|string>
     */
    protected $middleware = [
        // Runs defer() callbacks after the response; first, as in Laravel's own default stack
        InvokeDeferredCallbacks::class,
        // \App\Http\Middleware\TrustHosts::class,
        TrustProxies::class,
        HandleCors::class,
        PreventRequestsDuringMaintenance::class,
        BlockBannedIPs::class,
        // Ahead of the throttle exemption below, so an unverifiable webhook is
        // refused rather than merely let through unthrottled.
        VerifyStripeWebhookSecretConfigured::class,
        ThrottleNonApiRequests::class,
        ValidatePostSize::class,
        TrimStrings::class,
        ConvertEmptyStringsToNull::class,
        SetGlobalDataValues::class,
        ThrottleOldReplayRequests::class,
        TrackSlowRequests::class,
    ];

    /**
     * The application's route middleware groups.
     *
     * @var array<string, array<int, class-string|string>>
     */
    protected $middlewareGroups = [
        'web' => [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            VerifyCsrfToken::class,
            SubstituteBindings::class,
            CheckIfPatreonSupporter::class,
            RememberViewedPlayer::class,
            SetLocale::class,
            RedirectToClassicDesign::class,
        ],

        'api' => [
            // \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
            ValidateApiPostOrigin::class,
            LogInvalidApiInput::class,
            ThrottleRequests::class.':api',
            SubstituteBindings::class,
            AddDataSourceHeader::class,
        ],

        /*
         * External API. Stateless on purpose: no session, no CSRF, no
         * CheckIfPatreonSupporter, and no ValidateApiPostOrigin — that one 403s
         * anything without a heroesprofile Origin, which is every third-party
         * client there is.
         */
        'api.external' => [
            // First, so every error after it is in the caller's ?lang=
            SetApiLocale::class,
            ResolveApiKey::class,
            // Before the throttle, so a 429 is logged too.
            LogApiRequest::class,
            ThrottleRequests::class.':api-external',
            SubstituteBindings::class,
            // Last in the group, so on the way back it runs before the others but
            // still outside the route middleware — which is what matters, since it
            // has to see fixture output as well as live output.
            ConvertResponseToCsv::class,
            // After CSV in this list, so it runs first on the way back and CSV gets the _localized columns
            LocalizeApiResponse::class,
        ],

        /*
         * Twitch extension. Stateless like the external API, but without its key
         * guard: the uploader authenticates with its own key, the extension with
         * a Twitch JWT, and Cloud Tasks with an OIDC token — each per route.
         */
        'twitch' => [
            SubstituteBindings::class,
        ],
    ];

    /**
     * The application's middleware aliases.
     *
     * Aliases may be used instead of class names to conveniently assign middleware to routes and groups.
     *
     * @var array<string, class-string|string>
     */
    protected $middlewareAliases = [
        'localizeGameStrings' => LocalizeGameStrings::class,
        'auth' => Authenticate::class,
        'auth.basic' => AuthenticateWithBasicAuth::class,
        'auth.session' => AuthenticateSession::class,
        'cache.headers' => SetCacheHeaders::class,
        'can' => Authorize::class,
        'guest' => RedirectIfAuthenticated::class,
        'password.confirm' => RequirePassword::class,
        'precognitive' => HandlePrecognitiveRequests::class,
        'signed' => ValidateSignature::class,
        'throttle' => ThrottleRequests::class,
        'verified' => EnsureEmailIsVerified::class,
        'ensureBattlenetAuth' => EnsureBattlenetAuthenticated::class,
        'ensureApiAccountAuth' => EnsureApiAccountAuthenticated::class,
        'ensureApiAdmin' => EnsureApiAdmin::class,
        'requireApiTerms' => RequireApiTermsAcceptance::class,
        'requireApiProject' => RequireApiProjectDetails::class,
        'blockSuspendedApi' => BlockSuspendedApiAccount::class,
        'api.quota' => EnforceApiQuota::class,
        'api.fixtures' => ServeApiFixtures::class,
        'api.poison' => PoisonApiResponse::class,
        'api.ngs' => RequireNgsAccess::class,
        'api.admin' => RequireApiAdmin::class,
        'api.ngs.upload.validate' => ValidateNgsUpload::class,
        'checkIfPrivateProfilePage' => CheckIfPrivateProfilePage::class,
        'checkIfPrivateProfileData' => CheckIfPrivateProfileData::class,
        'restrictCustomGames' => RestrictCustomGames::class,
        'restrictDashboard' => RestrictDashboard::class,
        'refuseBannedDashboards' => RefuseBannedDashboards::class,
        'trimPagination' => TrimSitePagination::class,
        'logIpAndUserAgent' => LogIPAndUserAgent::class,
        'communitySupportRedirect' => CommunitySupportRedirect::class,
        'requireWebsiteAuthForAll' => RequireWebsiteAuthForAll::class,
        'cloud.tasks' => VerifyCloudTasksRequest::class,
        'uploader.signed' => VerifyUploaderSignature::class,
        'uploader.token' => AuthenticateUploaderToken::class,
        'twitch.uploader' => AuthenticateTwitchUploaderKey::class,
        'twitch.jwt' => VerifyTwitchExtensionJwt::class,
    ];
}
