<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AnimationsController;
use App\Http\Controllers\Api\Account\AccountController as ApiAccountController;
use App\Http\Controllers\Api\Account\AnalyticsLinkController as ApiAnalyticsLinkController;
use App\Http\Controllers\Api\Account\BillingController as ApiBillingController;
use App\Http\Controllers\Api\Account\ChangeEmailsController as ApiChangeEmailsController;
use App\Http\Controllers\Api\Account\PatreonLinkController as ApiPatreonLinkController;
use App\Http\Controllers\Api\Account\TwitchController as ApiTwitchController;
use App\Http\Controllers\Api\Admin\AdminConsoleController as ApiAdminConsoleController;
use App\Http\Controllers\Api\Admin\ChangeEmailsAdminController as ApiChangeEmailsAdminController;
use App\Http\Controllers\Api\Admin\DatabaseVmController as ApiDatabaseVmController;
use App\Http\Controllers\Api\Admin\ImpersonationController as ApiImpersonationController;
use App\Http\Controllers\Api\ApiHomeController;
use App\Http\Controllers\Api\Auth\EmailVerificationController as ApiEmailVerificationController;
use App\Http\Controllers\Api\Auth\LoginController as ApiLoginController;
use App\Http\Controllers\Api\Auth\PasswordResetController as ApiPasswordResetController;
use App\Http\Controllers\Api\Auth\RegisterController as ApiRegisterController;
use App\Http\Controllers\Api\DocsController as ApiDocsController;
use App\Http\Controllers\Api\LegalController as ApiLegalController;
use App\Http\Controllers\Api\MigratingController as ApiMigratingController;
use App\Http\Controllers\Api\TryItController as ApiTryItController;
use App\Http\Controllers\Auth\BattleNetController;
use App\Http\Controllers\Auth\PatreonController;
use App\Http\Controllers\Auth\UploaderSignInController;
use App\Http\Controllers\BattletagSearchController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Esports\CCL\CCLController;
use App\Http\Controllers\Esports\EsportsController;
use App\Http\Controllers\Esports\HeroesInternational\HeroesInternationalController;
use App\Http\Controllers\Esports\MastersClash\MastersClashController;
use App\Http\Controllers\Esports\NGS\NGSController;
use App\Http\Controllers\Esports\NGS\NGSSingleDivisionController;
use App\Http\Controllers\Esports\NutCup\NutCupController;
use App\Http\Controllers\Esports\Other\EsportOtherController;
use App\Http\Controllers\FaqController;
use App\Http\Controllers\GithubChangeController;
use App\Http\Controllers\Global\GlobalCompositionsController;
use App\Http\Controllers\Global\GlobalDraftController;
use App\Http\Controllers\Global\GlobalDrafterController;
use App\Http\Controllers\Global\GlobalHeroMapStatsController;
use App\Http\Controllers\Global\GlobalHeroMatchupsTalentsController;
use App\Http\Controllers\Global\GlobalHeroMatchupStatsController;
use App\Http\Controllers\Global\GlobalHeroOverviewController;
use App\Http\Controllers\Global\GlobalHeroStatsController;
use App\Http\Controllers\Global\GlobalTalentBuilderController;
use App\Http\Controllers\Global\GlobalTalentStatsController;
use App\Http\Controllers\HeroesController;
use App\Http\Controllers\MainPageController;
use App\Http\Controllers\MatchPredictionGameController;
use App\Http\Controllers\MatchSearchController;
use App\Http\Controllers\PollController;
use App\Http\Controllers\PreMatchController;
use App\Http\Controllers\PrivacyPolicyController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicBoardsController;
use App\Http\Controllers\RedesignController;
use App\Http\Controllers\ReplayDownloadController;
use App\Http\Controllers\SingleMatchController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TermsOfServiceController;
use App\Http\Controllers\Tools\ActivityGraphsController;
use App\Http\Controllers\Tools\AutoBattlerController;
use App\Http\Controllers\Tools\RandomizeMeController;
use App\Http\Controllers\TwitchPageController;
use App\Http\Controllers\UploadController;
use App\Http\Controllers\V2\Global\GlobalLeaderboardController;
use App\Http\Controllers\V2\Global\GlobalPartyStatsController;
use App\Http\Controllers\XalatathRecapController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::fallback(function () {
    return response()->view('errors.404', [], 404);
});

// Route::middleware(['requireWebsiteAuthForAll', 'logIpAndUserAgent'])->group(function () {
// Route::middleware(['communitySupportRedirect', 'logIpAndUserAgent'])->group(function () {
Route::middleware(['logIpAndUserAgent'])->group(function () {
    Route::get('/', [MainPageController::class, 'show']);

    // Testing routes
    // Route::get('/test', [MainPageController::class, 'test']);
    // Route::get('/testJS', [MainPageController::class, 'testJS']);

    // Error page previews for design work, local only: /Error/Preview/403, 404, 429 or 500
    if (app()->isLocal()) {
        Route::get('/Error/Preview/{code}', fn (string $code) => response()->view("errors.$code", [], (int) $code))
            ->whereIn('code', ['403', '404', '429', '500']);
    }

    Route::redirect('/Search', '/', 301);

    Route::get('/Contact', [ContactController::class, 'show']);

    Route::get('/Privacy/Policy', [PrivacyPolicyController::class, 'show']);
    Route::get('/Terms/Of/Service', [TermsOfServiceController::class, 'show']);
    Route::get('/Team', [TeamController::class, 'show']);
    Route::get('/Redesign/2026', [RedesignController::class, 'show']);

    Route::get('/FAQ', [FaqController::class, 'show']);
    Route::get('/Event/Xalatath', [XalatathRecapController::class, 'show']);
    Route::get('/Event/Xalatath/Card/{battletag}/{blizz_id}/{region}', [XalatathRecapController::class, 'showCard'])
        ->whereNumber('blizz_id')
        ->whereNumber('region');

    // Streamers using the Twitch extension, and the code of conduct they agree to.
    Route::get('/Twitch', [TwitchPageController::class, 'index']);
    Route::get('/Twitch/Guidelines', [TwitchPageController::class, 'guidelines']);

    // The page posts to the public API's ingestion endpoint, which is where the
    // upload actually happens — nothing is uploaded through this route.
    Route::get('/Upload', [UploadController::class, 'show']);
    Route::get('/Upload/Embed', [UploadController::class, 'embed']);
    Route::get('/Upload/Widget', [UploadController::class, 'widget']);
    Route::get('/Upload/Uploader', [UploadController::class, 'uploader']);

    // The match page's download button. Battlenet auth, a per-person daily limit,
    // and no API key — the public API's replays/download is a separate thing for
    // API customers.
    Route::get('/Match/Single/{replayID}/Download', ReplayDownloadController::class)
        ->whereNumber('replayID')
        ->middleware('ensureBattlenetAuth')
        ->name('replay.download');

    Route::get('/Github/Change/Log', [GithubChangeController::class, 'show']);

    Route::get('/battletag/searched/{userinput}/{type}', [BattletagSearchController::class, 'show']);

    // Login
    Route::get('/Authenticate/Battlenet', [BattleNetController::class, 'show']);
    Route::get('/Battlenet/Logout', [BattleNetController::class, 'logout']);

    Route::get('/redirect/authenticate/battlenet', [BattleNetController::class, 'redirectToProvider']);
    Route::get('/authenticate/battlenet/success', [BattleNetController::class, 'handleProviderCallback']);
    Route::get('/Authenticate/Battlenet/Failed', [BattleNetController::class, 'handleProviderCallbackFailed']);
    // The uploader's optional Battle.net sign-in (UploaderSignInController); signing one out from the account page
    Route::get('/Uploader/SignIn', [UploaderSignInController::class, 'start'])->middleware('ensureBattlenetAuth');
    Route::post('/Uploader/SignOut/{uploaderTokenID}', [UploaderSignInController::class, 'revokeFromAccount'])->whereNumber('uploaderTokenID')->middleware('ensureBattlenetAuth');

    Route::get('/authenticate/patreon', [PatreonController::class, 'redirectToProvider'])->middleware('ensureBattlenetAuth');
    Route::get('/authenticate/patreon/success', [PatreonController::class, 'handleProviderCallback'])->middleware('ensureBattlenetAuth');
    Route::get('/Authenticate/Patreon/Failed', [PatreonController::class, 'handleProviderCallbackFailed']);

    Route::get('/Community/Support', [MainPageController::class, 'showSupport']);

    Route::get('/Global/Hero/Maps/', [GlobalHeroMapStatsController::class, 'show']);
    Route::get('/Global/Hero/Maps/{hero}', [GlobalHeroMapStatsController::class, 'show']);
    Route::get('/Global/Hero', [GlobalHeroStatsController::class, 'show']);
    // The overview with made-up numbers, for design work; before {hero}, which would take the name
    Route::get('/Global/Hero/DataVisualization', [GlobalHeroOverviewController::class, 'sample']);
    Route::get('/Global/Hero/{hero}', [GlobalHeroOverviewController::class, 'show']);

    Route::get('/Global/Matchups/Talents', [GlobalHeroMatchupsTalentsController::class, 'show']);
    Route::get('/Global/Matchups/Talents/{hero}/{allyenemy}', [GlobalHeroMatchupsTalentsController::class, 'show']);

    Route::get('/Global/Matchups', [GlobalHeroMatchupStatsController::class, 'show']);
    Route::get('/Global/Matchups/{hero}', [GlobalHeroMatchupStatsController::class, 'show']);

    Route::get('/Global/Draft', [GlobalDraftController::class, 'show']);
    Route::get('/Drafter', [GlobalDrafterController::class, 'show']);
    Route::get('/Global/Draft/{hero}', [GlobalDraftController::class, 'show']);

    Route::get('/Heroes', [HeroesController::class, 'index']);
    Route::get('/Heroes/{hero}', [HeroesController::class, 'show']);
    // The same data for its cards on the dashboard
    Route::post('/Heroes/Board', [HeroesController::class, 'board'])->middleware(['restrictDashboard', 'throttle:60,1']);

    Route::get('/Global/Talents/', [GlobalTalentStatsController::class, 'show']);
    Route::get('/Global/Talents/Builder', [GlobalTalentBuilderController::class, 'show']);
    Route::get('/Global/Talents/Builder/{hero}', [GlobalTalentBuilderController::class, 'show']);
    Route::get('/Global/Talents/{hero}', [GlobalTalentStatsController::class, 'show']);

    Route::get('/Global/Leaderboard/', [GlobalLeaderboardController::class, 'show']);

    Route::get('/Global/Compositions', [GlobalCompositionsController::class, 'show']);

    Route::get('/Global/Party', [GlobalPartyStatsController::class, 'show']);

    // Community polls: anyone can view, voting needs a Battle.net login
    Route::get('Poll/{slug}', [PollController::class, 'show'])->middleware('ensureBattlenetAuth:optional');

    // Logged in User Settings
    Route::get('Profile/Settings', [ProfileController::class, 'showSettings'])->middleware('ensureBattlenetAuth');

    // Its card writes are in api.php's v2 group
    Route::get('Dashboard', [DashboardController::class, 'show'])->middleware(['ensureBattlenetAuth', 'restrictDashboard', 'refuseBannedDashboards']);
    // The site's example boards, view-only: ?board= picks one
    Route::get('Dashboard/Examples', [DashboardController::class, 'site'])->middleware('restrictDashboard');
    Route::get('Dashboard/Terms', [DashboardController::class, 'terms'])->middleware('restrictDashboard');
    // Boards published for everyone: the list, a board, and for admins one waiting for approval
    Route::get('Dashboard/Boards', [PublicBoardsController::class, 'show'])->middleware('restrictDashboard');
    Route::get('Dashboard/Boards/{id}', [DashboardController::class, 'published'])->whereNumber('id')->middleware('restrictDashboard');
    Route::get('Dashboard/Boards/{id}/{copy}', [DashboardController::class, 'published'])->whereNumber('id')->where('copy', 'waiting')->middleware(['ensureApiAdmin', 'restrictDashboard']);
    // A board shared read-only: anyone with the link
    Route::get('Dashboard/Shared/{token}', [DashboardController::class, 'shared'])->where('token', '[A-Za-z0-9]{40}')->middleware('restrictDashboard');

    // The "Classic design" / "New design" links: saves the choice, then the same page on the other host
    Route::get('Design/{design}', [ProfileController::class, 'switchDesign'])->whereIn('design', ['new', 'classic']);

    // Analytics for the logged-in account's own season games, and the replay viewer for any season
    // match (allowlisted for now)
    // Non-patrons and logged-out visitors get the info page
    Route::get('Analytics', [AnalyticsController::class, 'show'])->middleware('ensureBattlenetAuth:optional');
    Route::get('Analytics/{section}', [AnalyticsController::class, 'show'])->where('section', AnalyticsController::SECTION_PATTERN)->middleware('ensureBattlenetAuth:optional');
    // Whose Analytics the dashboard's cards show: the viewer's own, or the sample
    Route::post('Analytics/Board', [AnalyticsController::class, 'board'])->middleware(['ensureBattlenetAuth:optional', 'restrictDashboard', 'throttle:60,1']);
    // A frozen sample of one account's analytics, open to everyone
    Route::get('Analytics/Sample', [AnalyticsController::class, 'sample']);
    // localizeGameStrings: talents in the chosen language, as on the api/v1 data endpoints
    Route::post('Analytics/Sample/Data/{tab}', [AnalyticsController::class, 'sampleData'])->whereAlpha('tab')->middleware(['throttle:60,1', 'localizeGameStrings']);
    Route::get('Analytics/Sample/Match/Single', [AnalyticsController::class, 'sampleReplay']);
    Route::get('Analytics/Sample/Match/Single/Data', [AnalyticsController::class, 'sampleReplayData'])->middleware(['throttle:30,1', 'localizeGameStrings']);
    Route::get('Analytics/Sample/Match/Single/Performance', [AnalyticsController::class, 'sampleReplayPerformance'])->middleware('throttle:30,1');
    Route::middleware('ensureBattlenetAuth')->group(function () {
        Route::post('Analytics/Trial', [AnalyticsController::class, 'startTrial'])->middleware('throttle:10,1');
        Route::post('Analytics/Data/{tab}', [AnalyticsController::class, 'data'])->whereAlpha('tab')->middleware(['throttle:60,1', 'localizeGameStrings']);
        Route::get('Analytics/Match/Single/{replayID}/Replay', [AnalyticsController::class, 'replay'])->whereNumber('replayID');
        Route::get('Analytics/Match/Single/{replayID}/{section?}', [AnalyticsController::class, 'showMatch'])->whereNumber('replayID')->where('section', AnalyticsController::MATCH_SECTION_PATTERN);
        Route::get('Analytics/Match/Single/{replayID}/Data', [AnalyticsController::class, 'replayData'])->whereNumber('replayID')->middleware(['throttle:30,1', 'localizeGameStrings']);
        Route::get('Analytics/Match/Single/{replayID}/Performance', [AnalyticsController::class, 'replayPerformance'])->whereNumber('replayID')->middleware('throttle:30,1');
        Route::get('Analytics/Match/Single/{replayID}/Status', [AnalyticsController::class, 'replayStatus'])->whereNumber('replayID')->middleware('throttle:60,1');
    });

    // The old addresses, from before the rename
    Route::permanentRedirect('DeepAnalytics', '/Analytics');
    Route::get('DeepAnalytics/Replay/{replayID}', fn (string $replayID) => redirect('/Analytics/Match/Single/'.$replayID.'/Replay', 301))->whereNumber('replayID');

    // Player data
    // Player pages on V2 for both designs. A page whose controller has no V2 copy uses the V1 one
    $player = function (string $controller) {
        $v2 = 'App\\Http\\Controllers\\V2\\Player\\'.$controller;

        return class_exists($v2) ? $v2 : 'App\\Http\\Controllers\\V1\\Player\\'.$controller;
    };

    Route::get('Player/{battletag}/{blizz_id}/{region}', [$player('PlayerController'), 'show'])->middleware('checkIfPrivateProfilePage');
    Route::get('Player/{battletag}/{blizz_id}/{region}/FriendFoe', [$player('FriendFoeController'), 'show'])->middleware('checkIfPrivateProfilePage');
    Route::get('Player/{battletag}/{blizz_id}/{region}/Party', [$player('PlayerPartyController'), 'show'])->middleware('checkIfPrivateProfilePage');
    Route::get('Player/{battletag}/{blizz_id}/{region}/Hero', [$player('PlayerHeroesController'), 'showAll'])->middleware('checkIfPrivateProfilePage');
    Route::get('Player/{battletag}/{blizz_id}/{region}/Hero/{hero}', [$player('PlayerHeroesController'), 'showSingle'])->middleware('checkIfPrivateProfilePage');
    Route::get('Player/{battletag}/{blizz_id}/{region}/Matchups', [$player('PlayerMatchupsController'), 'show'])->middleware('checkIfPrivateProfilePage');
    Route::get('Player/{battletag}/{blizz_id}/{region}/Role', [$player('PlayerRolesController'), 'showAll'])->middleware('checkIfPrivateProfilePage');
    Route::get('Player/{battletag}/{blizz_id}/{region}/Role/{role}', [$player('PlayerRolesController'), 'showSingle'])->middleware('checkIfPrivateProfilePage');
    Route::get('Player/{battletag}/{blizz_id}/{region}/Map', [$player('PlayerMapsController'), 'showAll'])->middleware('checkIfPrivateProfilePage');
    Route::get('Player/{battletag}/{blizz_id}/{region}/Map/{map}', [$player('PlayerMapsController'), 'showSingle'])->middleware('checkIfPrivateProfilePage');
    Route::get('Player/{battletag}/{blizz_id}/{region}/Talents', [$player('PlayerTalentsController'), 'show'])->middleware('checkIfPrivateProfilePage');
    Route::get('Player/{battletag}/{blizz_id}/{region}/Talents/{hero}', [$player('PlayerTalentsController'), 'show'])->middleware('checkIfPrivateProfilePage');
    Route::get('Player/{battletag}/{blizz_id}/{region}/MMR', [$player('PlayerMMRController'), 'show'])->middleware('checkIfPrivateProfilePage');
    Route::get('Player/{battletag}/{blizz_id}/{region}/Awards', [$player('PlayerAwardsController'), 'show'])->middleware('checkIfPrivateProfilePage');
    Route::get('Player/{battletag}/{blizz_id}/{region}/Match/History', [$player('PlayerMatchHistory'), 'show'])->middleware('checkIfPrivateProfilePage');
    Route::get('Player/{battletag}/{blizz_id}/{region}/Match/Latest', [$player('PlayerMatchHistory'), 'showLatest'])->middleware('checkIfPrivateProfilePage');

    Route::get('Match/Search', [MatchSearchController::class, 'show']);
    // The rest of what it needs as the dashboard's cards; Randomize Me's the same
    Route::post('Match/Search/Board', [MatchSearchController::class, 'board'])->middleware(['restrictDashboard', 'throttle:60,1']);

    Route::get('Match/Single/{replayID}', [SingleMatchController::class, 'showWithoutEsport']);

    Route::get('/Match/Single/', function (Request $request) {
        $replayID = $request->query('replayID');

        if ($replayID) {
            return redirect("/Match/Single/$replayID", 301);
        }

        return redirect('/');
    });

    Route::get('Esports/{esport}/Match/Single/{replayID}', [SingleMatchController::class, 'showWithEsport']);

    Route::get('Esports', [EsportsController::class, 'show']);
    // The rest of what an esports page needs as the dashboard's cards
    Route::post('Esports/Board', [EsportsController::class, 'board'])->middleware(['restrictDashboard', 'throttle:60,1']);

    Route::permanentRedirect('NGS', '/Esports/NGS');
    Route::get('Esports/NGS', [NGSController::class, 'show']);
    Route::get('Esports/NGS/Division/{division}', [NGSSingleDivisionController::class, 'show']);

    Route::get('Esports/CCL', [CCLController::class, 'show']);
    Route::get('Esports/{esport}/Organization/{team}', [EsportsController::class, 'showSingleTeam']);

    Route::get('Esports/Other', [EsportOtherController::class, 'show']);
    Route::get('Esports/Other/{series}', [EsportOtherController::class, 'showSeries']);
    Route::get('Esports/Other/{series}/Team/{team}', [EsportOtherController::class, 'showSingleTeam']);
    Route::get('Esports/Other/{series}/Match/Single/{replayID}', [EsportOtherController::class, 'showWithEsport']);
    Route::get('Esports/Other/{series}/Player/{battletag}/{blizz_id}', [EsportOtherController::class, 'showPlayer']);
    Route::get('Esports/Other/{series}/Player/{battletag}/{blizz_id}/FriendFoe', [EsportsController::class, 'showEsportPlayerFriendFoe']);
    Route::get('Esports/Other/{series}/Player/{battletag}/{blizz_id}/Matchups', [EsportsController::class, 'showEsportPlayerMatchups']);
    Route::get('Esports/Other/{series}/Player/{battletag}/{blizz_id}/Talents', [EsportsController::class, 'showEsportPlayerTalents']);
    Route::get('Esports/Other/{series}/Player/{battletag}/{blizz_id}/Talents/{hero}', [EsportsController::class, 'showEsportPlayerTalents']);
    Route::get('Esports/Other/{series}/Player/{battletag}/{blizz_id}/Hero', [EsportsController::class, 'showEsportPlayerHeroes']);
    Route::get('Esports/Other/{series}/Player/{battletag}/{blizz_id}/Hero/{hero}', [EsportsController::class, 'showEsportPlayerHero']);
    Route::get('Esports/Other/{series}/Player/{battletag}/{blizz_id}/Map', [EsportsController::class, 'showEsportPlayerMaps']);
    Route::get('Esports/Other/{series}/Player/{battletag}/{blizz_id}/Map/{map}', [EsportsController::class, 'showEsportPlayerMap']);
    Route::get('Esports/Other/{series}/Player/{battletag}/{blizz_id}/Role', [EsportsController::class, 'showEsportPlayerRoles']);
    Route::get('Esports/Other/{series}/Player/{battletag}/{blizz_id}/Role/{role}', [EsportsController::class, 'showEsportPlayerRole']);
    Route::get('Esports/Other/{series}/Player/{battletag}/{blizz_id}/Match/Latest', [EsportsController::class, 'showEsportPlayerLatestMatch']);

    Route::get('Esports/Other/{series}/Player/{battletag}/{blizz_id}/Match/History', [EsportOtherController::class, 'showPlayerMatchHistory']);
    Route::get('Esports/Other/{series}/Team/{team}/Match/History', [EsportOtherController::class, 'showTeamMatchHistory']);

    Route::get('Esports/{esport}/Team/{team}', [EsportsController::class, 'showSingleTeam']);
    Route::get('Esports/{esport}/Player/{battletag}/{blizz_id}/FriendFoe', [EsportsController::class, 'showEsportPlayerFriendFoe'])->where('esport', 'NGS|CCL|MastersClash|HeroesInternational');
    Route::get('Esports/{esport}/Player/{battletag}/{blizz_id}/Matchups', [EsportsController::class, 'showEsportPlayerMatchups'])->where('esport', 'NGS|CCL|MastersClash|HeroesInternational');
    Route::get('Esports/{esport}/Player/{battletag}/{blizz_id}/Talents', [EsportsController::class, 'showEsportPlayerTalents'])->where('esport', 'NGS|CCL|MastersClash|HeroesInternational');
    Route::get('Esports/{esport}/Player/{battletag}/{blizz_id}/Talents/{hero}', [EsportsController::class, 'showEsportPlayerTalents'])->where('esport', 'NGS|CCL|MastersClash|HeroesInternational');
    Route::get('Esports/{esport}/Player/{battletag}/{blizz_id}/Hero', [EsportsController::class, 'showEsportPlayerHeroes'])->where('esport', 'NGS|CCL|MastersClash|HeroesInternational');
    Route::get('Esports/{esport}/Player/{battletag}/{blizz_id}/Hero/{hero}', [EsportsController::class, 'showEsportPlayerHero'])->where('esport', 'NGS|CCL|MastersClash|HeroesInternational');
    Route::get('Esports/{esport}/Player/{battletag}/{blizz_id}/Map', [EsportsController::class, 'showEsportPlayerMaps'])->where('esport', 'NGS|CCL|MastersClash|HeroesInternational');
    Route::get('Esports/{esport}/Player/{battletag}/{blizz_id}/Map/{map}', [EsportsController::class, 'showEsportPlayerMap'])->where('esport', 'NGS|CCL|MastersClash|HeroesInternational');
    Route::get('Esports/{esport}/Player/{battletag}/{blizz_id}/Role', [EsportsController::class, 'showEsportPlayerRoles'])->where('esport', 'NGS|CCL|MastersClash|HeroesInternational');
    Route::get('Esports/{esport}/Player/{battletag}/{blizz_id}/Role/{role}', [EsportsController::class, 'showEsportPlayerRole'])->where('esport', 'NGS|CCL|MastersClash|HeroesInternational');
    Route::get('Esports/{esport}/Player/{battletag}/{blizz_id}/Match/Latest', [EsportsController::class, 'showEsportPlayerLatestMatch'])->where('esport', 'NGS|CCL|MastersClash|HeroesInternational');
    Route::get('Esports/{esport}/Player/{battletag}/{blizz_id}', [EsportsController::class, 'showPlayer']);

    Route::get('Esports/{esport}/Player/{battletag}/{blizz_id}/Match/History', [EsportsController::class, 'showPlayerMatchHistory']);
    Route::get('Esports/{esport}/Team/{team}/Match/History', [EsportsController::class, 'showTeamMatchHistory']);
    Route::get('Esports/NGS/Division/{division}/Match/History', [NGSSingleDivisionController::class, 'showDivisionMatchHistory']);

    Route::get('Esports/NutCup', [NutCupController::class, 'show']);

    Route::get('Esports/MastersClash', [MastersClashController::class, 'show']);

    Route::get('Esports/HeroesInternational', [HeroesInternationalController::class, 'show']);

    Route::get('Match/Prediction/Game', [MatchPredictionGameController::class, 'show']);

    Route::get('Tools/RandomizeMe', [RandomizeMeController::class, 'show']);
    Route::post('Tools/RandomizeMe/Board', [RandomizeMeController::class, 'board'])->middleware('throttle:60,1');
    Route::get('Tools/Activity', [ActivityGraphsController::class, 'show']);
    Route::get('Tools/AutoBattler', [AutoBattlerController::class, 'show']);

    Route::get('/PreMatch/Results/', function (Request $request) {
        $prematchID = $request->query('prematchID');

        if ($prematchID) {
            return redirect("/PreMatch/Results/$prematchID", 301);
        }

        return redirect('/');
    });
    Route::get('/PreMatch/Results/{prematchID}', [PreMatchController::class, 'show']);

});

// API developer portal. Own layout, own guard, no ads.
Route::middleware(['logIpAndUserAgent'])->prefix('Api')->group(function () {
    Route::get('/', [ApiHomeController::class, 'index']);
    Route::get('/DeveloperTier', [ApiHomeController::class, 'developerTier']);
    Route::get('/EndpointLimits', [ApiHomeController::class, 'endpointLimits']);
    // A Patreon post published this as /Api/Endpoint/Limits.
    Route::get('/Endpoint/Limits', fn () => redirect('/Api/EndpointLimits', 301));

    Route::get('/Docs', [ApiDocsController::class, 'index']);
    Route::get('/Docs/changelog.atom', [ApiDocsController::class, 'changelogFeed']);
    Route::get('/Docs/llm.md', [ApiDocsController::class, 'markdown']);
    Route::get('/Docs/openapi.json', [ApiDocsController::class, 'openApi']);
    Route::get('/Migrating', [ApiMigratingController::class, 'index']);

    // Outside the terms guard — an account being held for re-acceptance has to be
    // able to read what it is accepting.
    Route::get('/Terms', [ApiLegalController::class, 'terms']);
    Route::get('/Privacy', [ApiLegalController::class, 'privacy']);
    Route::post('/Terms/Accept', [ApiLegalController::class, 'accept'])->middleware('ensureApiAccountAuth');

    Route::get('/Login', [ApiLoginController::class, 'show']);
    // Login throttling is per email+IP in the controller, not per IP here.
    Route::post('/Login', [ApiLoginController::class, 'login']);
    Route::post('/Logout', [ApiLoginController::class, 'logout']);

    Route::get('/Register', [ApiRegisterController::class, 'show']);
    Route::post('/Register', [ApiRegisterController::class, 'register'])->middleware('throttle:contact');

    // Signed (checked in the controller), and deliberately outside the auth group:
    // mail clients open links in whatever browser they like, rarely the one holding
    // the session.
    Route::get('/Email/Verify/{id}/{hash}', [ApiEmailVerificationController::class, 'verify'])
        ->name('api.verification.verify');

    // From the change emails. Signed (checked in the controller) and outside the auth group, like email verification
    Route::match(['get', 'post'], '/ChangeEmails/Unsubscribe/{account}', [ApiChangeEmailsController::class, 'unsubscribeLink'])
        ->whereNumber('account')
        ->name('api.change-emails.unsubscribe');

    // Send now, from the admin's ready email. Signed (checked in the controller), no login
    Route::match(['get', 'post'], '/ChangeEmails/Send', [ApiChangeEmailsAdminController::class, 'sendFromEmail'])
        ->name('api.change-emails.send');

    Route::get('/Password/Forgot', [ApiPasswordResetController::class, 'showRequestForm']);
    Route::post('/Password/Forgot', [ApiPasswordResetController::class, 'sendResetLink'])->middleware('throttle:contact');
    Route::get('/Password/Reset/{token}', [ApiPasswordResetController::class, 'showResetForm'])->name('api.password.reset');
    Route::post('/Password/Reset', [ApiPasswordResetController::class, 'reset'])->middleware('throttle:contact');

    Route::middleware(['ensureApiAccountAuth', 'requireApiTerms', 'requireApiProject'])->group(function () {
        // Executes one public endpoint for the signed-in account, charged to its
        // own key. Behind the portal guard: it acts as the account.
        Route::post('/Docs/Try', ApiTryItController::class)->middleware('throttle:docs-try');

        // Patreon-backed access. Its own callback, registered separately on the
        // Patreon app: the main site's writes `battlenet_accounts_id`, which is not
        // an identity an API account can be found through.
        Route::get('/Patreon/Link', [ApiPatreonLinkController::class, 'redirectToProvider']);
        Route::get('/Patreon/Callback', [ApiPatreonLinkController::class, 'handleProviderCallback']);
        Route::post('/Patreon/Unlink', [ApiPatreonLinkController::class, 'unlink']);

        Route::get('/Account', [ApiAccountController::class, 'index']);
        Route::get('/Account/Billing', [ApiBillingController::class, 'show']);

        // Twitch extension setup, shown as a section of /Api/Account. Both callbacks
        // are separate redirect URIs, which have to be registered on the Twitch
        // extension app and the Blizzard app.
        Route::get('/Twitch/Link', [ApiTwitchController::class, 'redirectToTwitch']);
        Route::get('/Twitch/Callback', [ApiTwitchController::class, 'handleTwitchCallback']);
        Route::get('/Twitch/Battlenet/Link', [ApiTwitchController::class, 'redirectToBattlenet']);
        Route::get('/Twitch/Battlenet/Callback', [ApiTwitchController::class, 'handleBattlenetCallback']);

        // Player Analytics through a paid API plan: link the Battle.net account it unlocks. The callback
        // is its own redirect URI on the Blizzard app.
        Route::get('/Analytics/Battlenet/Link', [ApiAnalyticsLinkController::class, 'redirectToBattlenet']);
        Route::get('/Analytics/Battlenet/Callback', [ApiAnalyticsLinkController::class, 'handleBattlenetCallback']);
        Route::post('/Analytics/Battlenet/Unlink', [ApiAnalyticsLinkController::class, 'unlink']);

        // Gated on the grant rather than on admin mode, so an admin looking at the
        // site as a customer keeps the door back. See EnsureApiAdmin.
        Route::get('/Admin', [ApiAdminConsoleController::class, 'show'])
            ->middleware('ensureApiAdmin');

        Route::get('/Admin/Database', [ApiDatabaseVmController::class, 'show'])
            ->middleware('ensureApiAdmin');

        Route::post('/Admin/Impersonate/{id}', [ApiImpersonationController::class, 'start'])
            ->middleware('ensureApiAdmin')
            ->whereNumber('id');

        // No admin guard: by the time this is called the session is the customer's.
        Route::post('/Admin/Impersonate/Stop', [ApiImpersonationController::class, 'stop']);
    });
});

// Ads.txt redirects
Route::redirect('/ads.txt', 'https://adstxt.venatusmedia.com/60f587eddd63d722e7e57bc1_ads.txt');
Route::redirect('/ads.txt', 'https://adstxt.venatusmedia.com/60f587eddd63d722e7e57bc1_ads.txt')->name('ads.txt');

Route::redirect('http://www.{any}/ads.txt', 'https://adstxt.venatusmedia.com/60f587eddd63d722e7e57bc1_ads.txt');
Route::redirect('http://www.{any}/ads.txt', 'https://adstxt.venatusmedia.com/60f587eddd63d722e7e57bc1_ads.txt')->name('www.ads.txt');

Route::redirect('https://www.{any}/ads.txt', 'https://adstxt.venatusmedia.com/60f587eddd63d722e7e57bc1_ads.txt');
Route::redirect('https://www.{any}/ads.txt', 'https://adstxt.venatusmedia.com/60f587eddd63d722e7e57bc1_ads.txt')->name('https.www.ads.txt');

Route::redirect('https://{any}/ads.txt', 'https://adstxt.venatusmedia.com/60f587eddd63d722e7e57bc1_ads.txt');
Route::redirect('https://{any}/ads.txt', 'https://adstxt.venatusmedia.com/60f587eddd63d722e7e57bc1_ads.txt')->name('https.ads.txt');

Route::get('/Animation/Deathwing', [AnimationsController::class, 'showDeathwing']);
Route::get('/Animation/Tassadar', [AnimationsController::class, 'showTassadar']);

// Fresh token for a page left open past its session (app.js retries a 419 with it). Never cached.
Route::get('/Session/CsrfToken', fn () => response()->json(['token' => csrf_token()])->header('Cache-Control', 'no-store, private'))
    ->middleware('throttle:30,1');
Route::post('/Event/Xalatath/Card', [XalatathRecapController::class, 'uploadCard'])->middleware('throttle:xalatath-card');
