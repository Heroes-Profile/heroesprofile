<?php

use App\Http\Controllers\Api\Account\AccountController as ApiAccountController;
use App\Http\Controllers\Api\Account\ApiKeyController;
use App\Http\Controllers\Api\Account\BillingController;
use App\Http\Controllers\Api\Account\ChangeEmailsController;
use App\Http\Controllers\Api\Account\TwitchController;
use App\Http\Controllers\Api\Admin\AdminConsoleController;
use App\Http\Controllers\Api\Admin\ChangeEmailsAdminController;
use App\Http\Controllers\Api\Admin\DatabaseVmController;
use App\Http\Controllers\Api\Admin\PollAdminController;
use App\Http\Controllers\Api\Admin\PublishedBoardAdminController;
use App\Http\Controllers\Api\Admin\TwitchAdminController;
use App\Http\Controllers\ApiChangelogWorkerController;
use App\Http\Controllers\BattletagSearchController;
use App\Http\Controllers\BoardsWaitingWorkerController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardPublishController;
use App\Http\Controllers\DashboardRecipeController;
use App\Http\Controllers\DashboardStatsController;
use App\Http\Controllers\DashboardTrackedController;
use App\Http\Controllers\Esports\CCL\CCLController;
use App\Http\Controllers\Esports\EsportsController;
use App\Http\Controllers\Esports\HeroesInternational\HeroesInternationalController;
use App\Http\Controllers\Esports\MastersClash\MastersClashController;
use App\Http\Controllers\Esports\NGS\NGSController;
use App\Http\Controllers\Esports\NGS\NGSScoutingController;
use App\Http\Controllers\Esports\NGS\NGSSingleDivisionController;
use App\Http\Controllers\Esports\Other\EsportOtherController;
use App\Http\Controllers\Global\GlobalCompositionsController;
use App\Http\Controllers\Global\GlobalDebugController;
use App\Http\Controllers\Global\GlobalDraftController;
use App\Http\Controllers\Global\GlobalDrafterController;
use App\Http\Controllers\Global\GlobalHeroMapStatsController;
use App\Http\Controllers\Global\GlobalHeroMatchupsTalentsController;
use App\Http\Controllers\Global\GlobalHeroMatchupStatsController;
use App\Http\Controllers\Global\GlobalHeroOverviewController;
use App\Http\Controllers\Global\GlobalHeroStatsController;
use App\Http\Controllers\Global\GlobalLeaderboardController;
use App\Http\Controllers\Global\GlobalPartyStatsController;
use App\Http\Controllers\Global\GlobalQueryStatusController;
use App\Http\Controllers\Global\GlobalQueryWorkerController;
use App\Http\Controllers\Global\GlobalTalentBuilderController;
use App\Http\Controllers\Global\GlobalTalentStatsController;
use App\Http\Controllers\HelpChatController;
use App\Http\Controllers\HelpDigestWorkerController;
use App\Http\Controllers\MainPageController;
use App\Http\Controllers\MatchPredictionGameController;
use App\Http\Controllers\MatchSearchController;
use App\Http\Controllers\Player\PlayerRealRankController;
use App\Http\Controllers\PollController;
use App\Http\Controllers\PreMatchController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicBoardsController;
use App\Http\Controllers\SingleMatchController;
use App\Http\Controllers\Tools\ActivityGraphsController;
use App\Http\Controllers\Tools\AutoBattlerController;
use App\Http\Controllers\Tools\RandomizeMeController;
use App\Http\Controllers\V2;
use App\Http\Controllers\V2\Player\FriendFoeController;
use App\Http\Controllers\V2\Player\PlayerAwardsController;
use App\Http\Controllers\V2\Player\PlayerController;
use App\Http\Controllers\V2\Player\PlayerHeroesMapsRolesController;
use App\Http\Controllers\V2\Player\PlayerMatchHistory;
use App\Http\Controllers\V2\Player\PlayerMatchupsController;
use App\Http\Controllers\V2\Player\PlayerMMRController;
use App\Http\Controllers\V2\Player\PlayerPartyController;
use App\Http\Controllers\V2\Player\PlayerTalentsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::prefix('v1')->middleware(['api', 'cloud.tasks'])->group(function () {
    Route::post('internal/global/process', [GlobalQueryWorkerController::class, 'process']);
    Route::post('internal/boards/waiting', [BoardsWaitingWorkerController::class, 'send']);
    Route::post('internal/help-digest/build', [HelpDigestWorkerController::class, 'build']);
    Route::post('internal/api-changelog/send', [ApiChangelogWorkerController::class, 'send']);
    Route::post('internal/api-changelog/ready', [ApiChangelogWorkerController::class, 'ready']);
});

Route::prefix('v1')->middleware(['web', 'ensureApiAccountAuth'])->group(function () {
    // Handing a suspended account a working key, or taking its money for access it
    // does not have, are the two things the portal must not do. Revoking a key,
    // cancelling a subscription and reading invoices all stay open — see
    // BlockSuspendedApiAccount.
    Route::post('account/keys', [ApiKeyController::class, 'store'])->middleware('blockSuspendedApi');
    Route::post('account/keys/revoke', [ApiKeyController::class, 'revoke']);
    Route::post('account/test-mode', [ApiAccountController::class, 'setTestMode'])->middleware('blockSuspendedApi');
    Route::post('account/admin-mode', [ApiAccountController::class, 'setAdminMode']);
    Route::post('account/migrate', [ApiAccountController::class, 'migrate'])->middleware('blockSuspendedApi');

    // Dismissing the warning banner. The timestamp it writes is what shows notice
    // was given, so it stays available to a suspended account too.
    Route::post('account/warning/acknowledge', [ApiAccountController::class, 'acknowledgeWarning']);

    // Not blocked while suspended: pointing us at the surface they have just fixed
    // is part of getting reinstated.
    Route::post('account/project', [ApiAccountController::class, 'setProject']);

    Route::post('account/name', [ApiAccountController::class, 'setName']);
    Route::post('account/change-emails', [ChangeEmailsController::class, 'save']);
    Route::post('account/header-display', [ApiAccountController::class, 'setHeaderDisplay']);
    Route::post('account/password', [ApiAccountController::class, 'changePassword'])->middleware('throttle:contact');
    Route::post('account/email/resend', [ApiAccountController::class, 'resendVerification'])->middleware('throttle:contact');

    Route::post('account/billing/setup-intent', [BillingController::class, 'setupIntent']);
    Route::post('account/billing/payment-method', [BillingController::class, 'savePaymentMethod']);
    Route::post('account/billing/subscribe', [BillingController::class, 'subscribe'])->middleware('blockSuspendedApi');
    Route::post('account/billing/cancel', [BillingController::class, 'cancel']);
    Route::post('account/billing/resume', [BillingController::class, 'resume'])->middleware('blockSuspendedApi');
    Route::get('account/billing/invoices', [BillingController::class, 'invoices']);

    // Twitch extension. A new uploader key and a public listing are both refused
    // while suspended; turning things off and disconnecting are not.
    Route::post('account/twitch/key', [TwitchController::class, 'rotateKey'])->middleware('blockSuspendedApi');
    Route::post('account/twitch/settings', [TwitchController::class, 'saveSettings']);
    Route::post('account/twitch/listing', [TwitchController::class, 'saveListing'])->middleware('blockSuspendedApi');
    Route::post('account/twitch/unlink', [TwitchController::class, 'unlink']);

    // Admin console. Same session guard as the rest of the portal, plus the grant.
    Route::middleware('ensureApiAdmin')->prefix('admin')->group(function () {
        Route::post('accounts/search', [AdminConsoleController::class, 'search']);
        Route::get('accounts/{id}', [AdminConsoleController::class, 'account']);
        Route::get('accounts/{id}/activity', [AdminConsoleController::class, 'accountActivity'])->whereNumber('id');
        Route::post('accounts/{id}/flag', [AdminConsoleController::class, 'setFlag']);
        Route::post('accounts/{id}/poison', [AdminConsoleController::class, 'setPoison']);
        Route::get('poison/trace', [AdminConsoleController::class, 'poisonTrace']);
        Route::post('accounts/{id}/approvals/{approvalId}/notes', [AdminConsoleController::class, 'approvalNotes'])
            ->whereNumber(['id', 'approvalId']);

        // The enforcement ladder. Separate routes rather than one action parameter:
        // terminating cancels a subscription, and that is not something a mistyped
        // string should be able to reach.
        Route::post('accounts/{id}/info', [AdminConsoleController::class, 'info']);
        Route::post('accounts/{id}/warn', [AdminConsoleController::class, 'warn']);
        Route::post('accounts/{id}/suspend', [AdminConsoleController::class, 'suspend']);
        Route::post('accounts/{id}/terminate', [AdminConsoleController::class, 'terminate']);
        Route::post('accounts/{id}/reinstate', [AdminConsoleController::class, 'reinstate']);
        Route::post('accounts/{id}/note', [AdminConsoleController::class, 'note']);
        Route::post('accounts/{id}/approve', [AdminConsoleController::class, 'approve']);
        Route::get('activity', [AdminConsoleController::class, 'activity']);
        Route::get('metrics', [AdminConsoleController::class, 'metrics']);
        Route::get('usage', [AdminConsoleController::class, 'usage']);
        Route::get('approvals/pending', [AdminConsoleController::class, 'pendingApprovals']);

        // Change emails: the test copy goes to the admin only; send mails every subscriber
        Route::get('change-emails', [ChangeEmailsAdminController::class, 'index']);
        Route::post('change-emails/test', [ChangeEmailsAdminController::class, 'test'])->middleware('throttle:contact');
        Route::post('change-emails/send', [ChangeEmailsAdminController::class, 'send']);
        Route::post('change-emails/announcement/test', [ChangeEmailsAdminController::class, 'announcementTest'])->middleware('throttle:contact');
        Route::post('change-emails/announcement/send', [ChangeEmailsAdminController::class, 'announcementSend']);

        // Twitch extension channels: listing moderation, suspension and comps.
        Route::get('twitch', [TwitchAdminController::class, 'index']);
        Route::post('twitch/{id}/listing', [TwitchAdminController::class, 'setListingHidden'])->whereNumber('id');
        Route::post('twitch/{id}/suspend', [TwitchAdminController::class, 'setSuspended'])->whereNumber('id');
        Route::post('twitch/{id}/comp', [TwitchAdminController::class, 'setComp'])->whereNumber('id');

        // Community polls
        Route::get('polls', [PollAdminController::class, 'index']);
        Route::post('polls', [PollAdminController::class, 'store']);
        Route::get('polls/{id}', [PollAdminController::class, 'show'])->whereNumber('id');
        Route::post('polls/{id}', [PollAdminController::class, 'update'])->whereNumber('id');
        Route::post('polls/{id}/close', [PollAdminController::class, 'close'])->whereNumber('id');

        // Dashboard boards sent for approval
        Route::get('boards', [PublishedBoardAdminController::class, 'index']);
        Route::get('boards/{id}/text', [PublishedBoardAdminController::class, 'text'])->whereNumber('id');
        Route::get('boards/shared/{id}/text', [PublishedBoardAdminController::class, 'sharedText'])->whereNumber('id');
        Route::post('boards/shared/{id}', [PublishedBoardAdminController::class, 'setShared'])->whereNumber('id');
        Route::post('boards/{id}/check', [PublishedBoardAdminController::class, 'check'])->whereNumber('id');
        Route::post('boards/{id}/approve', [PublishedBoardAdminController::class, 'approve'])->whereNumber('id');
        Route::post('boards/{id}/reject', [PublishedBoardAdminController::class, 'reject'])->whereNumber('id');
        Route::post('boards/{id}/keep', [PublishedBoardAdminController::class, 'keep'])->whereNumber('id');
        Route::post('boards/{id}/remove', [PublishedBoardAdminController::class, 'remove'])->whereNumber('id');
        Route::post('boards/ban', [PublishedBoardAdminController::class, 'ban']);
        Route::post('boards/unban', [PublishedBoardAdminController::class, 'unban']);

        // Database VM dashboard (analyticaldb + MySQL)
        Route::get('database/vm', [DatabaseVmController::class, 'vm']);
        Route::get('database/analyticaldb', [DatabaseVmController::class, 'analyticaldb']);
        Route::get('database/analyticaldb/queries', [DatabaseVmController::class, 'analyticaldbQueries']);
        Route::post('database/analyticaldb/kill', [DatabaseVmController::class, 'killAnalyticalDb']);
        Route::get('database/mysql', [DatabaseVmController::class, 'mysql']);
        Route::post('database/mysql/kill', [DatabaseVmController::class, 'killMySql']);
        Route::get('database/history', [DatabaseVmController::class, 'history']);
        Route::get('database/mysql/history', [DatabaseVmController::class, 'mysqlHistory']);
    });
});

// The site's own calls; their paginated lists carry page numbers only (TrimSitePagination)
//
// v1 is frozen: it is what production and old.heroesprofile.com (resources/old) call. Behaviour changes go in v2, which
// the new design (resources/js) calls. A controller that changes gets a copy under App\Http\Controllers\V2\ and the
// v1 one stays as it is; v2 routes to unchanged controllers point at the v1 ones. Shared code (GlobalDataService,
// models) only changes in ways v1 doesn't notice. v1 and v2 share the cache tables, so v2 keeps its own rows
// (a version in each player_stats_cache key) and never reads or deletes v1's (profile_page is v1 only).
// v1 stays for good: old.heroesprofile.com keeps running on it. Once any of a page's backend moves to v2, the whole page
// does for the redesign: web.php picks the V1 or V2 controller for its page route by host (ClassicDesign::active()).
Route::prefix('v1')->middleware(['web', 'localizeGameStrings', 'trimPagination'])->group(function () {
    Route::get('global/debug/config', [GlobalDebugController::class, 'config']);
    Route::get('global/status/{jobId}', [GlobalQueryStatusController::class, 'show']);
    Route::post('main/footer/data', [MainPageController::class, 'getFooterData']);

    Route::post('main/header/data', [MainPageController::class, 'getHeaderAlertData']);

    Route::post('battletag/search', [BattletagSearchController::class, 'battletagSearch'])->middleware('throttle:battletag-search');

    Route::post('global/hero', [GlobalHeroStatsController::class, 'getGlobalHeroData']);

    Route::post('global/talents/builder', [GlobalTalentBuilderController::class, 'getData']);

    Route::post('global/talents/builder/replays', [GlobalTalentBuilderController::class, 'getReplayData']);

    Route::post('global/talents/', [GlobalTalentStatsController::class, 'getGlobalHeroTalentData']);

    Route::post('global/talents/build', [GlobalTalentStatsController::class, 'getGlobalHeroTalentBuildData']);
    Route::post('global/talents/build/all', [GlobalTalentStatsController::class, 'getGlobalHeroTalentBuildDataAll']);

    Route::post('tools/randomize-me', [RandomizeMeController::class, 'getRandomBuild']);
    Route::post('tools/activity/players/unique', [ActivityGraphsController::class, 'getUniquePlayersPerMonth']);
    Route::post('tools/auto-battler/talents', [AutoBattlerController::class, 'getHeroTalents']);

    Route::post('global/leaderboard', [GlobalLeaderboardController::class, 'getLeaderboardData']);
    Route::post('global/leaderboard/calculate/rating', [GlobalLeaderboardController::class, 'getLeaderboardRating']);

    Route::post('global/hero/map', [GlobalHeroMapStatsController::class, 'getHeroStatMapData']);
    Route::post('global/hero/map/all', [GlobalHeroMapStatsController::class, 'getAllHeroesMapData']);

    Route::post('global/matchups', [GlobalHeroMatchupStatsController::class, 'getHeroMatchupData']);

    Route::post('global/matchups/talents', [GlobalHeroMatchupsTalentsController::class, 'getHeroMatchupsTalentsData']);

    Route::post('global/compositions', [GlobalCompositionsController::class, 'getCompositionsData']);

    Route::post('global/compositions/heroes', [GlobalCompositionsController::class, 'getTopHeroData']);

    Route::post('global/draft', [GlobalDraftController::class, 'getDraftData']);
    Route::post('drafter/draft-order', [GlobalDrafterController::class, 'getDraftOrderData']);
    Route::post('drafter/hero-strength', [GlobalDrafterController::class, 'getHeroStrength']);
    Route::post('drafter/composition', [GlobalDrafterController::class, 'getCompositionData']);

    Route::post('global/party', [GlobalPartyStatsController::class, 'getPartyStats']);

    Route::post('player', [PlayerController::class, 'getPlayerData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);

    Route::post('player/realrank', [PlayerRealRankController::class, 'getData'])->middleware(['checkIfPrivateProfileData']);

    Route::post('player/friendfoe', [FriendFoeController::class, 'getFriendFoeData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);
    Route::post('player/friendfoe/search', [BattletagSearchController::class, 'friendFoeSearch'])->middleware(['throttle:battletag-search', 'checkIfPrivateProfileData']);

    Route::post('player/party', [PlayerPartyController::class, 'getPartyData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);

    Route::post('player/matchups', [PlayerMatchupsController::class, 'getMatchupData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);

    Route::post('player/heroes/all', [PlayerHeroesMapsRolesController::class, 'getData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);

    Route::post('player/heroes/single', [PlayerHeroesMapsRolesController::class, 'getData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);

    Route::post('player/roles/all/', [PlayerHeroesMapsRolesController::class, 'getData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);

    Route::post('/player/role/single', [PlayerHeroesMapsRolesController::class, 'getData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);

    Route::post('player/maps/all/', [PlayerHeroesMapsRolesController::class, 'getData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);

    Route::post('player/maps/single', [PlayerHeroesMapsRolesController::class, 'getData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);

    Route::post('player/find/max/stat/match', [PlayerHeroesMapsRolesController::class, 'findMatch'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);

    Route::post('player/talents/', [PlayerTalentsController::class, 'getPlayerTalentData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);

    Route::post('player/talents/build', [PlayerTalentsController::class, 'getPlayerTalentData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);
    Route::post('player/talents/build/heroes', [PlayerTalentsController::class, 'getPlayerTalentBuildHeroes'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);
    Route::post('player/talents/build/hero', [PlayerTalentsController::class, 'getPlayerTalentBuildHero'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);

    Route::post('player/mmr', [PlayerMMRController::class, 'getData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);
    Route::post('player/awards', [PlayerAwardsController::class, 'getData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);
    Route::post('player/awards/games', [PlayerAwardsController::class, 'getAwardGames'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);

    Route::post('match/single', [SingleMatchController::class, 'getData']);
    Route::post('match/single/mmr', [SingleMatchController::class, 'getMmrStatus'])->middleware('throttle:60,1');
    Route::post('prematch', [PreMatchController::class, 'getData']);
    Route::post('prematch/recent', [PreMatchController::class, 'getRecentGames']);
    Route::post('prematch/mode', [PreMatchController::class, 'getMode']);

    Route::post('profile/save/settings', [ProfileController::class, 'saveSettings']);
    Route::post('profile/remove/patreon', [ProfileController::class, 'removePatreon']);
    Route::post('profile/set/account/visibility', [ProfileController::class, 'setAccountVisibility']);

    Route::post('player/match/history', [PlayerMatchHistory::class, 'getData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);

    Route::post('player/match/history/details', [PlayerMatchHistory::class, 'getMatchDetails'])->middleware('checkIfPrivateProfileData');

    Route::post('esports/ngs/standings', [NGSController::class, 'getStandingData']);
    Route::post('esports/ngs/divisions', [NGSController::class, 'getDivisionData']);
    Route::post('esports/ngs/teams', [NGSController::class, 'getTeamsData']);

    Route::post('esports/ngs/player/search', [NGSController::class, 'playerSearch']);
    Route::post('esports/other/{series}/player/search', [EsportOtherController::class, 'playerSearch']);

    Route::post('esports/ngs/matches', [EsportsController::class, 'getRecentMatchData']);
    Route::post('esports/{esport}/player/friendfoe', [EsportsController::class, 'getEsportPlayerFriendFoe'])->where('esport', 'ngs|ccl|mastersclash|heroesinternational');
    Route::post('esports/{esport}/player/matchups', [EsportsController::class, 'getEsportPlayerMatchups'])->where('esport', 'ngs|ccl|mastersclash|heroesinternational');
    Route::post('esports/{esport}/player/talents', [EsportsController::class, 'getEsportPlayerTalents'])->where('esport', 'ngs|ccl|mastersclash|heroesinternational');
    Route::post('esports/{esport}/player/talents/builds', [EsportsController::class, 'getEsportPlayerTalentBuilds'])->where('esport', 'ngs|ccl|mastersclash|heroesinternational');
    Route::post('esports/{esport}/player/heroes', [EsportsController::class, 'getEsportPlayerHeroes'])->where('esport', 'ngs|ccl|mastersclash|heroesinternational');
    Route::post('esports/{esport}/player/maps', [EsportsController::class, 'getEsportPlayerMaps'])->where('esport', 'ngs|ccl|mastersclash|heroesinternational');
    Route::post('esports/{esport}/player/roles', [EsportsController::class, 'getEsportPlayerRoles'])->where('esport', 'ngs|ccl|mastersclash|heroesinternational');
    Route::post('esports/{esport}/player/role', [EsportsController::class, 'getEsportPlayerRole'])->where('esport', 'ngs|ccl|mastersclash|heroesinternational');
    Route::post('esports/{esport}/player/hero', [EsportsController::class, 'getEsportPlayerHero'])->where('esport', 'ngs|ccl|mastersclash|heroesinternational');
    Route::post('esports/{esport}/player/map', [EsportsController::class, 'getEsportPlayerMap'])->where('esport', 'ngs|ccl|mastersclash|heroesinternational');
    Route::post('esports/{esport}/player/match/history', [EsportsController::class, 'getEsportPlayerMatchHistory'])->where('esport', 'ngs|ccl|mastersclash|heroesinternational');
    Route::post('esports/other/{series}/player/friendfoe', [EsportsController::class, 'getEsportPlayerFriendFoe'])->where('series', '(?!single/)[^/]+');
    Route::post('esports/other/{series}/player/matchups', [EsportsController::class, 'getEsportPlayerMatchups'])->where('series', '(?!single/)[^/]+');
    Route::post('esports/other/{series}/player/talents', [EsportsController::class, 'getEsportPlayerTalents'])->where('series', '(?!single/)[^/]+');
    Route::post('esports/other/{series}/player/talents/builds', [EsportsController::class, 'getEsportPlayerTalentBuilds'])->where('series', '(?!single/)[^/]+');
    Route::post('esports/other/{series}/player/heroes', [EsportsController::class, 'getEsportPlayerHeroes'])->where('series', '(?!single/)[^/]+');
    Route::post('esports/other/{series}/player/maps', [EsportsController::class, 'getEsportPlayerMaps'])->where('series', '(?!single/)[^/]+');
    Route::post('esports/other/{series}/player/roles', [EsportsController::class, 'getEsportPlayerRoles'])->where('series', '(?!single/)[^/]+');
    Route::post('esports/other/{series}/player/role', [EsportsController::class, 'getEsportPlayerRole'])->where('series', '(?!single/)[^/]+');
    Route::post('esports/other/{series}/player/hero', [EsportsController::class, 'getEsportPlayerHero'])->where('series', '(?!single/)[^/]+');
    Route::post('esports/other/{series}/player/map', [EsportsController::class, 'getEsportPlayerMap'])->where('series', '(?!single/)[^/]+');
    Route::post('esports/other/{series}/player/match/history', [EsportsController::class, 'getEsportPlayerMatchHistory'])->where('series', '(?!single/)[^/]+');
    Route::post('esports/ngs/hero/stats', [EsportsController::class, 'getOverallHeroStats']);
    Route::post('esports/ngs/hero/talents/stats', [EsportsController::class, 'getOverallTalentStats']);

    Route::post('esports/other/{series}/hero/stats', [EsportOtherController::class, 'getOverallHeroStats']);
    Route::post('esports/other/{series}/hero/talents/stats', [EsportOtherController::class, 'getOverallTalentStats']);

    Route::post('esports/ngs/division/single', [NGSSingleDivisionController::class, 'getSingleDivisionData']);
    Route::post('esport/division/match/history', [NGSSingleDivisionController::class, 'getSingleDivisionMatchHistory']);

    Route::post('esports/single/team', [EsportsController::class, 'getData']);
    Route::post('esports/single/team/matches', [EsportsController::class, 'getRecentMatchData']);
    Route::post('esports/other/single/team', [EsportOtherController::class, 'getData']);

    Route::post('esports/other/get/all/matches', [EsportOtherController::class, 'getAllMatches']);

    Route::post('esports/single/player', [EsportsController::class, 'getData']);
    Route::post('esports/other/single/player', [EsportOtherController::class, 'getData']);
    Route::post('esports/other/single/player/match/history', [EsportOtherController::class, 'getDataSinglePlayerMatchHistory']);

    Route::post('esports/single/player/match/history', [EsportsController::class, 'getDataSinglePlayerMatchHistory']);
    Route::post('esports/team/match/history', [EsportsController::class, 'getTeamMatchHistoryData']);
    Route::post('esports/other/team/match/history', [EsportOtherController::class, 'getTeamMatchHistoryData']);

    Route::post('esports/single/player/hero', [EsportsController::class, 'getData']);
    Route::post('esports/single/player/map', [EsportsController::class, 'getData']);

    Route::post('esports/other/single/player/hero', [EsportOtherController::class, 'getData']);
    Route::post('esports/other/single/player/map', [EsportOtherController::class, 'getData']);

    Route::post('esports/ccl/organizations', [CCLController::class, 'getOrganizationData']);
    Route::post('esports/ccl/matches', [EsportsController::class, 'getRecentMatchData']);

    Route::post('esports/ccl/hero/stats', [EsportsController::class, 'getOverallHeroStats']);
    Route::post('esports/ccl/hero/talents/stats', [EsportsController::class, 'getOverallTalentStats']);

    Route::post('esports/nutcup/hero/stats', [EsportsController::class, 'getOverallHeroStats']);
    Route::post('esports/nutcup/hero/talents/stats', [EsportsController::class, 'getOverallTalentStats']);

    Route::post('esports/mastersclash/teams', [MastersClashController::class, 'getTeamsData']);
    Route::post('esports/mastersclash/matches', [EsportsController::class, 'getRecentMatchData']);
    Route::post('esports/mastersclash/hero/stats', [EsportsController::class, 'getOverallHeroStats']);
    Route::post('esports/mastersclash/hero/talents/stats', [EsportsController::class, 'getOverallTalentStats']);

    Route::post('esports/heroesinternational/teams', [HeroesInternationalController::class, 'getTeamsData']);
    Route::post('esports/heroesinternational/matches', [EsportsController::class, 'getRecentMatchData']);
    Route::post('esports/heroesinternational/hero/stats', [EsportsController::class, 'getOverallHeroStats']);
    Route::post('esports/heroesinternational/hero/talents/stats', [EsportsController::class, 'getOverallTalentStats']);

    Route::post('esports/other/teams', [EsportOtherController::class, 'getTeamData']);

    Route::post('contact', [ContactController::class, 'submitMessage'])->middleware('throttle:contact');

    Route::post('poll/{slug}/vote', [PollController::class, 'vote'])->middleware('throttle:10,1');
    // Help: search for anyone, then the logged-in assistant; the controller holds its daily limit
    Route::post('help/search', [HelpChatController::class, 'search'])->middleware(['ensureBattlenetAuth:optional', 'throttle:30,1']);
    Route::post('help/chat', [HelpChatController::class, 'ask'])->middleware(['ensureBattlenetAuth:optional', 'throttle:10,1']);

    Route::post('match/prediction/game', [MatchPredictionGameController::class, 'getReplayData']);
    Route::post('match/search', [MatchSearchController::class, 'getData'])->middleware(['throttle:match-search', 'restrictCustomGames:never']);
    Route::post('match/prediction/game/choose/winner', [MatchPredictionGameController::class, 'chooseWinner']);
    Route::post('match/prediction/game/skip/practice', [MatchPredictionGameController::class, 'skipPractice']);

});

// v2: only the endpoints whose behaviour differs from v1 (see the note above the v1 group). The new design calls these
// paths; everything else it still calls on v1.
Route::prefix('v2')->middleware(['web', 'localizeGameStrings', 'trimPagination'])->group(function () {
    // Player pages count new games into stored state instead of rebuilding (V2\Player\Concerns\IncrementalPlayerCache)
    Route::post('player', [PlayerController::class, 'getPlayerData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);
    Route::post('player/friendfoe', [FriendFoeController::class, 'getFriendFoeData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);
    // Unchanged controllers, here so the redesign's player pages call only v2
    Route::post('player/friendfoe/search', [BattletagSearchController::class, 'friendFoeSearch'])->middleware(['throttle:battletag-search', 'checkIfPrivateProfileData']);
    Route::post('player/realrank', [PlayerRealRankController::class, 'getData'])->middleware(['checkIfPrivateProfileData']);
    Route::post('player/party', [PlayerPartyController::class, 'getPartyData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);
    Route::post('player/matchups', [PlayerMatchupsController::class, 'getMatchupData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);
    Route::post('global/hero/overview', [GlobalHeroOverviewController::class, 'getData']);
    // Games by each player's own party size, not the team's makeup
    Route::post('global/party', [V2\Global\GlobalPartyStatsController::class, 'getPartyStats']);
    // Hero, Role and Map boards grouped by Player Rank
    Route::post('global/leaderboard', [V2\Global\GlobalLeaderboardController::class, 'getLeaderboardData']);
    // The Drafter's suggestions worked out on the server (DraftSuggestions), shared with the uploader's overlay; the
    // rest of the page's calls are the unchanged v1 controllers
    Route::post('drafter/suggestions', [V2\Global\GlobalDrafterSuggestionsController::class, 'getSuggestions']);
    Route::post('drafter/draft-order', [GlobalDrafterController::class, 'getDraftOrderData']);
    Route::post('drafter/hero-strength', [GlobalDrafterController::class, 'getHeroStrength']);
    Route::post('drafter/composition', [GlobalDrafterController::class, 'getCompositionData']);
    Route::post('global/hero', [GlobalHeroStatsController::class, 'getGlobalHeroData']);
    Route::post('player/heroes/all', [PlayerHeroesMapsRolesController::class, 'getData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);
    Route::post('player/heroes/single', [PlayerHeroesMapsRolesController::class, 'getData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);
    Route::post('player/roles/all/', [PlayerHeroesMapsRolesController::class, 'getData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);
    Route::post('/player/role/single', [PlayerHeroesMapsRolesController::class, 'getData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);
    Route::post('player/maps/all/', [PlayerHeroesMapsRolesController::class, 'getData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);
    Route::post('player/maps/single', [PlayerHeroesMapsRolesController::class, 'getData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);
    Route::post('player/find/max/stat/match', [PlayerHeroesMapsRolesController::class, 'findMatch'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);
    Route::post('player/talents/', [PlayerTalentsController::class, 'getPlayerTalentData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);
    Route::post('player/talents/build/heroes', [PlayerTalentsController::class, 'getPlayerTalentBuildHeroes'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);
    Route::post('player/mmr', [PlayerMMRController::class, 'getData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);
    Route::post('player/awards', [PlayerAwardsController::class, 'getData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);
    Route::post('player/awards/games', [PlayerAwardsController::class, 'getAwardGames'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);
    Route::post('player/match/history', [PlayerMatchHistory::class, 'getData'])->middleware(['checkIfPrivateProfileData', 'restrictCustomGames']);
    Route::post('player/match/latest', [PlayerMatchHistory::class, 'getLatest'])->middleware('checkIfPrivateProfileData');
    Route::post('player/match/history/details', [PlayerMatchHistory::class, 'getMatchDetails'])->middleware('checkIfPrivateProfileData');
    Route::middleware('restrictDashboard')->group(function () {
        // The dashboard's NGS scouting report on one team
        Route::post('esports/ngs/scouting', [NGSScoutingController::class, 'report'])->middleware('throttle:60,1');
        Route::post('esports/ngs/scouting/storm-league', [NGSScoutingController::class, 'stormLeague'])->middleware('throttle:60,1');
        // The logged-in account's own dashboard cards
        // Every stat card on a board in one query; open to shared boards' viewers, who are held to each player's privacy
        Route::post('dashboard/flair', [DashboardController::class, 'flair'])->middleware('throttle:60,1');
        Route::post('dashboard/old-league', [DashboardController::class, 'oldLeague'])->middleware(['checkIfPrivateProfileData', 'throttle:60,1']);
        Route::post('dashboard/stats', [DashboardStatsController::class, 'stats'])->middleware('throttle:60,1');
        // A user's own recipe. A shared board's viewers only run the ones saved on it
        Route::post('dashboard/shared/{token}/recipe/{cardId}', [DashboardRecipeController::class, 'shared'])->where('token', '[A-Za-z0-9]{40}')->whereNumber('cardId')->middleware('throttle:30,1');
        Route::get('dashboard/published', [PublicBoardsController::class, 'search'])->middleware('throttle:60,1');
        Route::get('dashboard/published/kit', [DashboardController::class, 'listKit'])->middleware('throttle:60,1');
        Route::get('dashboard/published/{id}/cards', [DashboardController::class, 'listed'])->whereNumber('id')->middleware('throttle:60,1');
        Route::get('dashboard/published/{id}/snapshot', [DashboardController::class, 'snapshotCards'])->whereNumber('id')->middleware('ensureApiAdmin');
        Route::post('dashboard/published/{id}/snapshot', [DashboardController::class, 'saveSnapshot'])->whereNumber('id')->middleware('ensureApiAdmin');
        Route::post('dashboard/published/{id}/{copy}/recipe/{cardId}', [DashboardRecipeController::class, 'published'])->whereNumber(['id', 'cardId'])->where('copy', 'live')->middleware('throttle:30,1');
        Route::post('dashboard/published/{id}/{copy}/recipe/{cardId}', [DashboardRecipeController::class, 'published'])->whereNumber(['id', 'cardId'])->where('copy', 'waiting')->middleware(['ensureApiAdmin', 'throttle:30,1']);
        Route::post('dashboard/site/{board}/recipe/{cardId}', [DashboardRecipeController::class, 'site'])->whereIn('board', array_keys(config('site_dashboard')))->whereNumber('cardId')->middleware('throttle:30,1');
        Route::post('dashboard/recipe', [DashboardRecipeController::class, 'run'])->middleware(['ensureBattlenetAuth', 'refuseBannedDashboards', 'throttle:30,1']);
        Route::middleware(['ensureBattlenetAuth', 'refuseBannedDashboards', 'throttle:60,1'])->group(function () {
            Route::post('dashboard/shared/{token}/report', [DashboardController::class, 'reportShared'])->where('token', '[A-Za-z0-9]{40}');
            Route::post('dashboard/cards', [DashboardController::class, 'store']);
            Route::post('dashboard/cards/layout', [DashboardController::class, 'layout']);
            Route::patch('dashboard/cards/{cardId}', [DashboardController::class, 'update'])->whereNumber('cardId');
            Route::delete('dashboard/cards/{cardId}', [DashboardController::class, 'destroy'])->whereNumber('cardId');
            // Recipes saved by name, to use on any card
            Route::get('dashboard/recipes', [DashboardController::class, 'recipes']);
            Route::post('dashboard/recipes', [DashboardController::class, 'storeRecipe']);
            Route::patch('dashboard/recipes/{recipeId}', [DashboardController::class, 'updateRecipe'])->whereNumber('recipeId');
            Route::delete('dashboard/recipes/{recipeId}', [DashboardController::class, 'destroyRecipe'])->whereNumber('recipeId');
            // The players an account keeps track of; only ever its own
            Route::get('dashboard/tracked', [DashboardTrackedController::class, 'index']);
            Route::post('dashboard/tracked', [DashboardTrackedController::class, 'store']);
            Route::post('dashboard/tracked/{trackedId}/vote', [DashboardTrackedController::class, 'vote'])->whereNumber('trackedId');
            Route::post('dashboard/tracked/{trackedId}/comments', [DashboardTrackedController::class, 'comment'])->whereNumber('trackedId');
            Route::delete('dashboard/tracked/{trackedId}/comments/{commentId}', [DashboardTrackedController::class, 'uncomment'])->whereNumber('trackedId')->whereAlphaNumeric('commentId');
            Route::delete('dashboard/tracked/{trackedId}', [DashboardTrackedController::class, 'destroy'])->whereNumber('trackedId');
            Route::post('dashboard/arrows', [DashboardController::class, 'storeArrow']);
            Route::post('dashboard/boards', [DashboardController::class, 'storeBoard']);
            Route::post('dashboard/published/{id}/vote', [PublicBoardsController::class, 'vote'])->whereNumber('id');
            Route::post('dashboard/published/{id}/report', [PublicBoardsController::class, 'report'])->whereNumber('id');
            Route::post('dashboard/published/{id}/copy', [DashboardController::class, 'copyPublished'])->whereNumber('id');
            Route::post('dashboard/site/{board}/copy', [DashboardController::class, 'copySite'])->whereIn('board', array_keys(config('site_dashboard')));
            Route::patch('dashboard/boards/{boardId}', [DashboardController::class, 'updateBoard'])->whereNumber('boardId');
            Route::delete('dashboard/boards/{boardId}', [DashboardController::class, 'destroyBoard'])->whereNumber('boardId');
            Route::post('dashboard/boards/{boardId}/reset', [DashboardController::class, 'resetBoard'])->whereNumber('boardId');
            Route::post('dashboard/boards/{boardId}/share', [DashboardController::class, 'shareBoard'])->whereNumber('boardId');
            Route::post('dashboard/boards/{boardId}/publish', [DashboardPublishController::class, 'store'])->whereNumber('boardId');
            Route::patch('dashboard/arrows/{arrowId}', [DashboardController::class, 'updateArrow'])->whereNumber('arrowId');
            Route::delete('dashboard/arrows/{arrowId}', [DashboardController::class, 'destroyArrow'])->whereNumber('arrowId');
        });
    });
});
