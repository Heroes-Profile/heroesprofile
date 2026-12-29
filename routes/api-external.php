<?php

use App\Http\Controllers\Api\External\DraftSampleController;
use App\Http\Controllers\Api\External\GlobalStatsController;
use App\Http\Controllers\Api\External\MatchController;
use App\Http\Controllers\Api\External\NgsController;
use App\Http\Controllers\Api\External\OverlayController;
use App\Http\Controllers\Api\External\PlayerController;
use App\Http\Controllers\Api\External\PreMatchController;
use App\Http\Controllers\Api\External\RankSampleController;
use App\Http\Controllers\Api\External\RealRankController;
use App\Http\Controllers\Api\External\ReferenceController;
use App\Http\Controllers\Api\External\ToolsController;
use App\Http\Controllers\Api\External\UploadController;
use App\Http\Controllers\Auth\UploaderSignInController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| External API v1
|--------------------------------------------------------------------------
|
| Mounted twice by RouteServiceProvider: on the API subdomain, and under
| `api/external/v1` so it is reachable before DNS moves.
|
| Every endpoint carries both keyed middlewares. `api.fixtures` serves example
| data to accounts that have not activated live data; `api.quota` charges the
| ones that have. `php artisan api:check-fixtures` fails if the two get out of
| step or a fixture file is missing.
|
| Global stats, and the jobs that deliver them, also carry `api.poison`, which
| marks live data for accounts flagged in the admin console.
|
*/

Route::get('maps', [ReferenceController::class, 'maps'])
    ->middleware(['api.fixtures:maps', 'api.quota:maps'])
    ->name('api.external.maps');

Route::get('heroes', [ReferenceController::class, 'heroes'])
    ->middleware(['api.fixtures:heroes', 'api.quota:heroes'])
    ->name('api.external.heroes');

Route::get('heroes/talents', [ReferenceController::class, 'talents'])
    ->middleware(['api.fixtures:heroes_talents', 'api.quota:heroes_talents'])
    ->name('api.external.heroes.talents');

Route::get('patches', [ReferenceController::class, 'patches'])
    ->middleware(['api.fixtures:patches', 'api.quota:patches'])
    ->name('api.external.patches');

Route::get('mmr/tier', [ReferenceController::class, 'mmrTier'])
    ->middleware(['api.fixtures:mmr_tier', 'api.quota:mmr_tier'])
    ->name('api.external.mmr.tier');

/*
| Player endpoints. Identified by `battletag` and `region` in the query string,
| the same pair the old API took; blizz_id is resolved server-side.
*/

Route::get('players', [PlayerController::class, 'profile'])
    ->middleware(['api.fixtures:player', 'api.quota:player'])
    ->name('api.external.players');

Route::get('players/lookup', [PlayerController::class, 'lookup'])
    ->middleware(['api.fixtures:player_lookup', 'api.quota:player_lookup'])
    ->name('api.external.players.lookup');

Route::get('players/awards', [PlayerController::class, 'awards'])
    ->middleware(['api.fixtures:player_awards', 'api.quota:player_awards'])
    ->name('api.external.players.awards');

Route::get('players/awards/games', [PlayerController::class, 'awardGames'])
    ->middleware(['api.fixtures:player_awards_games', 'api.quota:player_awards_games'])
    ->name('api.external.players.awards.games');

Route::get('players/matches', [PlayerController::class, 'matches'])
    ->middleware(['api.fixtures:player_match_history', 'api.quota:player_match_history'])
    ->name('api.external.players.matches');

Route::get('players/heroes', [PlayerController::class, 'heroes'])
    ->middleware(['api.fixtures:player_hero_all', 'api.quota:player_hero_all'])
    ->name('api.external.players.heroes');

Route::get('players/heroes/single', [PlayerController::class, 'hero'])
    ->middleware(['api.fixtures:player_hero_single', 'api.quota:player_hero_single'])
    ->name('api.external.players.heroes.single');

Route::get('players/maps', [PlayerController::class, 'maps'])
    ->middleware(['api.fixtures:player_map_all', 'api.quota:player_map_all'])
    ->name('api.external.players.maps');

Route::get('players/maps/single', [PlayerController::class, 'map'])
    ->middleware(['api.fixtures:player_map_single', 'api.quota:player_map_single'])
    ->name('api.external.players.maps.single');

Route::get('players/roles', [PlayerController::class, 'roles'])
    ->middleware(['api.fixtures:player_role_all', 'api.quota:player_role_all'])
    ->name('api.external.players.roles');

Route::get('players/roles/single', [PlayerController::class, 'role'])
    ->middleware(['api.fixtures:player_role_single', 'api.quota:player_role_single'])
    ->name('api.external.players.roles.single');

/*
| Current rating, and rating over time. The old API's `/Player/MMR` answered the
| first, so `players/mmr` does too — a porting caller finds what they expect at
| the URL they expect. History moved under `/history` rather than the reverse.
|
| The `/history` routes are declared first: `players/mmr/history` would otherwise
| be matched by nothing, since `players/mmr/heroes` and it share no prefix, but
| keeping the pair together is what stops one being edited without the other.
*/

Route::get('players/mmr/history', [PlayerController::class, 'mmrHistory'])
    ->middleware(['api.fixtures:player_mmr_history', 'api.quota:player_mmr_history'])
    ->name('api.external.players.mmr.history');

Route::get('players/mmr/history/heroes', [PlayerController::class, 'heroMmrHistory'])
    ->middleware(['api.fixtures:player_mmr_history_hero', 'api.quota:player_mmr_history_hero'])
    ->name('api.external.players.mmr.history.heroes');

Route::get('players/mmr/history/roles', [PlayerController::class, 'roleMmrHistory'])
    ->middleware(['api.fixtures:player_mmr_history_role', 'api.quota:player_mmr_history_role'])
    ->name('api.external.players.mmr.history.roles');

Route::get('players/mmr/history/maps', [PlayerController::class, 'mapMmrHistory'])
    ->middleware(['api.fixtures:player_mmr_history_map', 'api.quota:player_mmr_history_map'])
    ->name('api.external.players.mmr.history.maps');

Route::get('players/mmr', [PlayerController::class, 'mmr'])
    ->middleware(['api.fixtures:player_mmr', 'api.quota:player_mmr'])
    ->name('api.external.players.mmr');

Route::get('players/mmr/heroes', [PlayerController::class, 'heroMmr'])
    ->middleware(['api.fixtures:player_mmr_hero', 'api.quota:player_mmr_hero'])
    ->name('api.external.players.mmr.heroes');

Route::get('players/mmr/roles', [PlayerController::class, 'roleMmr'])
    ->middleware(['api.fixtures:player_mmr_role', 'api.quota:player_mmr_role'])
    ->name('api.external.players.mmr.roles');

Route::get('players/mmr/maps', [PlayerController::class, 'mapMmr'])
    ->middleware(['api.fixtures:player_mmr_map', 'api.quota:player_mmr_map'])
    ->name('api.external.players.mmr.maps');

Route::get('players/talents/build', [PlayerController::class, 'talentBuild'])
    ->middleware(['api.fixtures:player_talents_build', 'api.quota:player_talents_build'])
    ->name('api.external.players.talents.build');

Route::get('players/matchups', [PlayerController::class, 'matchups'])
    ->middleware(['api.fixtures:player_matchups', 'api.quota:player_matchups'])
    ->name('api.external.players.matchups');

Route::get('players/friendfoe', [PlayerController::class, 'friendFoe'])
    ->middleware(['api.fixtures:player_friendfoe', 'api.quota:player_friendfoe'])
    ->name('api.external.players.friendfoe');

Route::get('players/party', [PlayerController::class, 'party'])
    ->middleware(['api.fixtures:player_party', 'api.quota:player_party'])
    ->name('api.external.players.party');

/*
| Privacy feed. Every other endpoint refuses a private player at the point of the
| call; this is the only way to reach a copy already cached in someone else's
| database, and the terms of service require polling it daily.
|
| Not identified by battletag, unlike the rest of this block — it answers with
| whoever changed, not with a player the caller named.
*/

Route::get('players/privacy/changes', [PlayerController::class, 'privacyChanges'])
    ->middleware(['api.fixtures:player_privacy_changes', 'api.quota:player_privacy_changes'])
    ->name('api.external.players.privacy.changes');

/*
| Match reads. `replayID` is a path segment rather than a query parameter — it
| identifies the resource, and unlike a battletag it carries no characters that
| need encoding.
*/

Route::get('replays', [MatchController::class, 'index'])
    ->middleware(['api.fixtures:replay_index', 'api.quota:replay_index'])
    ->name('api.external.replays.index');

Route::get('replay/{replayID}', [MatchController::class, 'show'])
    ->whereNumber('replayID')
    ->middleware(['api.fixtures:replay_data', 'api.quota:replay_data'])
    ->name('api.external.replay.show');

Route::get('replay/{replayID}/bans', [MatchController::class, 'bans'])
    ->whereNumber('replayID')
    ->middleware(['api.fixtures:replay_ban', 'api.quota:replay_ban'])
    ->name('api.external.replay.bans');

Route::get('replay/{replayID}/draft', [MatchController::class, 'draft'])
    ->whereNumber('replayID')
    ->middleware(['api.fixtures:replay_draft', 'api.quota:replay_draft'])
    ->name('api.external.replay.draft');

Route::get('download/replay', [MatchController::class, 'download'])
    ->middleware(['api.fixtures:replay_download', 'api.quota:replay_download'])
    ->name('api.external.replay.download');

/*
| Global statistics. A cold query can run for minutes, so a cache miss answers
| 202 with a job id rather than holding the request open.
*/

Route::get('heroes/stats', [GlobalStatsController::class, 'heroStats'])
    ->middleware(['api.fixtures:heroes_stats', 'api.quota:heroes_stats', 'api.poison'])
    ->name('api.external.heroes.stats');

Route::get('heroes/matchups', [GlobalStatsController::class, 'heroMatchups'])
    ->middleware(['api.fixtures:heroes_matchups', 'api.quota:heroes_matchups', 'api.poison'])
    ->name('api.external.heroes.matchups');

Route::get('heroes/talents/details', [GlobalStatsController::class, 'talentDetails'])
    ->middleware(['api.fixtures:heroes_talents_details', 'api.quota:heroes_talents_details', 'api.poison'])
    ->name('api.external.heroes.talents.details');

Route::get('heroes/talents/builds', [GlobalStatsController::class, 'talentBuilds'])
    ->middleware(['api.fixtures:heroes_talents_builds', 'api.quota:heroes_talents_builds', 'api.poison'])
    ->name('api.external.heroes.talents.builds');

Route::get('compositions', [GlobalStatsController::class, 'compositions'])
    ->middleware(['api.fixtures:global_compositions', 'api.quota:global_compositions', 'api.poison'])
    ->name('api.external.compositions');

Route::get('compositions/heroes', [GlobalStatsController::class, 'compositionHeroes'])
    ->middleware(['api.fixtures:global_compositions_heroes', 'api.quota:global_compositions_heroes', 'api.poison'])
    ->name('api.external.compositions.heroes');

Route::get('draft', [GlobalStatsController::class, 'draft'])
    ->middleware(['api.fixtures:global_draft', 'api.quota:global_draft', 'api.poison'])
    ->name('api.external.draft');

Route::get('party', [GlobalStatsController::class, 'party'])
    ->middleware(['api.fixtures:global_party', 'api.quota:global_party', 'api.poison'])
    ->name('api.external.party');

Route::get('heroes/maps', [GlobalStatsController::class, 'heroMaps'])
    ->middleware(['api.fixtures:heroes_map_stats', 'api.quota:heroes_map_stats', 'api.poison'])
    ->name('api.external.heroes.maps');

Route::get('heroes/matchups/talents', [GlobalStatsController::class, 'heroMatchupTalents'])
    ->middleware(['api.fixtures:heroes_matchups_talents', 'api.quota:heroes_matchups_talents', 'api.poison'])
    ->name('api.external.heroes.matchups.talents');

Route::get('heroes/talents/builds/all', [GlobalStatsController::class, 'talentBuildsAll'])
    ->middleware(['api.fixtures:heroes_talents_builds_all', 'api.quota:heroes_talents_builds_all', 'api.poison'])
    ->name('api.external.heroes.talents.builds.all');

Route::get('heroes/talents/builder', [GlobalStatsController::class, 'talentBuilder'])
    ->middleware(['api.fixtures:talent_builder', 'api.quota:talent_builder', 'api.poison'])
    ->name('api.external.heroes.talents.builder');

Route::get('heroes/talents/builder/replays', [GlobalStatsController::class, 'talentBuilderReplays'])
    ->middleware(['api.fixtures:talent_builder_replays', 'api.quota:talent_builder_replays', 'api.poison'])
    ->name('api.external.heroes.talents.builder.replays');

Route::get('leaderboard', [GlobalStatsController::class, 'leaderboard'])
    ->middleware(['api.fixtures:leaderboard', 'api.quota:leaderboard', 'api.poison'])
    ->name('api.external.leaderboard');

/*
| Tools. Scoped to neither a patch nor a player, so no globals parameters.
*/

Route::get('tools/randomize', [ToolsController::class, 'randomize'])
    ->middleware(['api.fixtures:randomize_me', 'api.quota:randomize_me'])
    ->name('api.external.tools.randomize');

Route::get('tools/activity/players/unique', [ToolsController::class, 'uniquePlayers'])
    ->middleware(['api.fixtures:activity_unique_players', 'api.quota:activity_unique_players'])
    ->name('api.external.tools.activity.players.unique');

/*
| Job results. No quota middleware: polling is free, and the call that created
| the job has already been charged.
*/

Route::get('jobs/{jobId}', [GlobalStatsController::class, 'job'])
    ->middleware('api.poison')
    ->name('api.external.jobs');

/*
| NGS reads. One per section of the site's NGS pages, metered like any other read.
| `season` defaults to the latest on the NGS pages' endpoints; on the shared
| esports pages' (team, player, replay) absence means every season, as on the site.
*/

Route::get('ngs/standings', [NgsController::class, 'standings'])
    ->middleware(['api.fixtures:ngs_standings', 'api.quota:ngs_standings'])
    ->name('api.external.ngs.standings');

Route::get('ngs/divisions', [NgsController::class, 'divisions'])
    ->middleware(['api.fixtures:ngs_divisions', 'api.quota:ngs_divisions'])
    ->name('api.external.ngs.divisions');

Route::get('ngs/teams', [NgsController::class, 'teams'])
    ->middleware(['api.fixtures:ngs_teams', 'api.quota:ngs_teams'])
    ->name('api.external.ngs.teams');

Route::get('ngs/players/search', [NgsController::class, 'playerSearch'])
    ->middleware(['api.fixtures:ngs_player_search', 'api.quota:ngs_player_search'])
    ->name('api.external.ngs.players.search');

Route::get('ngs/matches', [NgsController::class, 'matches'])
    ->middleware(['api.fixtures:ngs_recent_matches', 'api.quota:ngs_recent_matches'])
    ->name('api.external.ngs.matches');

Route::get('ngs/heroes/stats', [NgsController::class, 'heroStats'])
    ->middleware(['api.fixtures:ngs_heroes_stats', 'api.quota:ngs_heroes_stats'])
    ->name('api.external.ngs.heroes.stats');

Route::get('ngs/heroes/talents/stats', [NgsController::class, 'heroTalentStats'])
    ->middleware(['api.fixtures:ngs_heroes_talents_stats', 'api.quota:ngs_heroes_talents_stats'])
    ->name('api.external.ngs.heroes.talents.stats');

Route::get('ngs/division', [NgsController::class, 'division'])
    ->middleware(['api.fixtures:ngs_division_single', 'api.quota:ngs_division_single'])
    ->name('api.external.ngs.division');

Route::get('ngs/division/matches', [NgsController::class, 'divisionMatches'])
    ->middleware(['api.fixtures:ngs_division_match_history', 'api.quota:ngs_division_match_history'])
    ->name('api.external.ngs.division.matches');

Route::get('ngs/team', [NgsController::class, 'team'])
    ->middleware(['api.fixtures:ngs_single_team', 'api.quota:ngs_single_team'])
    ->name('api.external.ngs.team');

Route::get('ngs/team/matches', [NgsController::class, 'teamMatches'])
    ->middleware(['api.fixtures:ngs_team_match_history', 'api.quota:ngs_team_match_history'])
    ->name('api.external.ngs.team.matches');

Route::get('ngs/player', [NgsController::class, 'player'])
    ->middleware(['api.fixtures:ngs_single_player', 'api.quota:ngs_single_player'])
    ->name('api.external.ngs.player');

Route::get('ngs/player/hero', [NgsController::class, 'playerHero'])
    ->middleware(['api.fixtures:ngs_single_player_hero', 'api.quota:ngs_single_player_hero'])
    ->name('api.external.ngs.player.hero');

Route::get('ngs/player/map', [NgsController::class, 'playerMap'])
    ->middleware(['api.fixtures:ngs_single_player_map', 'api.quota:ngs_single_player_map'])
    ->name('api.external.ngs.player.map');

Route::get('ngs/player/matches', [NgsController::class, 'playerMatches'])
    ->middleware(['api.fixtures:ngs_player_match_history', 'api.quota:ngs_player_match_history'])
    ->name('api.external.ngs.player.matches');

Route::get('ngs/replay/{replayID}', [NgsController::class, 'replay'])
    ->whereNumber('replayID')
    ->middleware(['api.fixtures:ngs_replay_data', 'api.quota:ngs_replay_data'])
    ->name('api.external.ngs.replay');

/*
| NGS ingestion. `api.ngs:upload` demands both NGS flags; no quota.
|
| The old route answered GET as well as POST — a replay upload behind a URL anyone
| could paste. POST only here.
|
| Validation runs ahead of the fixtures gate, so a test-mode caller gets the same
| 422s as a live one, and the example payload instead of a write to the NGS schema.
|
| The old API let any NGS key delete a match. Here deletion is admin only, and left
| out of the published spec.
*/

Route::post('ngs/games/upload', [NgsController::class, 'uploadGames'])
    ->middleware(['api.ngs:upload', 'api.ngs.upload.validate', 'api.fixtures:ngs_games_upload'])
    ->name('api.external.ngs.games.upload');

Route::delete('ngs/games/{replayID}', [NgsController::class, 'deleteGames'])
    ->whereNumber('replayID')
    ->middleware('api.admin')
    ->name('api.external.ngs.games.delete');

/*
| Ingestion. Anonymous permanently, so no key, no fixtures, and no quota —
| there is no account to charge. Its own per-IP limits stand in, carried over
| from the old route; the shared per-key limiter skips this one, because a
| client working through a backlog would exhaust the anonymous 20 a minute in
| seconds.
*/

$uploaderRoutes = function (string $name): void {
    Route::post('upload/heroesprofile/{source}', [UploadController::class, 'store'])
        ->middleware(['throttle:upload', 'throttle:upload-daily'])
        ->name($name.'upload');

    /*
    | The uploader's other keyless calls, each carrying the ceiling its old route
    | had. `replays/parsed` and `prematch` answer plain text rather than JSON: the
    | client string-compares the first and Int32.TryParses the second, so an
    | envelope on either would kill the feature silently. Do not "fix" them.
    */

    Route::get('replays/fingerprints/{fingerprint}', [UploadController::class, 'fingerprint'])
        ->middleware('throttle:replay-fingerprints')
        ->name($name.'replays.fingerprint');

    // The web uploader's order for files with no date in their name. Its own ceiling, not the upload one.
    Route::post('replays/date', [UploadController::class, 'gameDate'])
        ->middleware('throttle:replay-date')
        ->name($name.'replays.date');

    Route::get('replays/parsed', [UploadController::class, 'parsed'])
        ->middleware('throttle:replay-parsed')
        ->name($name.'replays.parsed');

    Route::post('prematch', [PreMatchController::class, 'store'])
        ->middleware('throttle:prematch')
        ->name($name.'prematch');

    // The mode, from the game's first storm save. Shares the lobby call's ceiling.
    Route::post('prematch/{prematchID}/mode', [PreMatchController::class, 'mode'])
        ->whereNumber('prematchID')
        ->middleware('throttle:prematch')
        ->name($name.'prematch.mode');
};

/*
| The same calls at two sets of paths. The desktop uploader from 3.0.5 calls them
| under uploader/ (named api.uploader.*, which keeps them out of the published
| spec). The paths without it are what the retired WPF uploader (2.x, reporting
| version 2.4.0.0), uploader 3.0.0-3.0.4 and the electron uploader call; they're
| to be retired about a month after 3.0.5 ships, once the 3.x installs have
| updated - remove this one line then. The WPF uploader's last update (2.9.1)
| uploads nothing and sends its users to the download page.
*/
$uploaderRoutes('api.external.');
Route::prefix('uploader')->group(fn () => $uploaderRoutes('api.uploader.'));

/*
| The in-game overlay in the uploader's Ranks build: draft suggestions, scouting
| and the match result. Keyless, but only a released build's signed request is
| taken (VerifyUploaderSignature), and one per-IP ceiling for all of them. The
| talent build and match calls are the API's own endpoints, unmetered here; the
| player's own stats need the optional sign-in's token (uploader.token).
*/

Route::prefix('uploader/overlay')->middleware(['throttle:overlay', 'uploader.signed'])->group(function () {
    Route::post('drafter', [OverlayController::class, 'drafter'])->name('api.uploader.overlay.drafter');
    Route::get('names', [OverlayController::class, 'names'])->name('api.uploader.overlay.names');
    Route::get('prematch/{prematchID}', [OverlayController::class, 'prematch'])
        ->whereNumber('prematchID')
        ->name('api.uploader.overlay.prematch');
    // The same lobby once the match is on: each player on the hero they're playing, and who's partied together
    Route::post('prematch/{prematchID}/heroes', [OverlayController::class, 'prematchHeroes'])
        ->whereNumber('prematchID')
        ->name('api.uploader.overlay.prematch.heroes');
    Route::get('prematch/{prematchID}/parties', [OverlayController::class, 'prematchParties'])
        ->whereNumber('prematchID')
        ->name('api.uploader.overlay.prematch.parties');
    // The optional Battle.net sign-in: the code the browser brought back for a token, and signing out
    Route::post('token', [UploaderSignInController::class, 'token'])->name('api.uploader.overlay.token');
    Route::delete('token', [UploaderSignInController::class, 'revoke'])->middleware('uploader.token')->name('api.uploader.overlay.token.revoke');
    // The signed-in player's own heroes on one map
    Route::get('me/map', [OverlayController::class, 'myMap'])->middleware('uploader.token')->name('api.uploader.overlay.me.map');
    Route::get('me/heroes', [OverlayController::class, 'myHeroes'])->middleware('uploader.token')->name('api.uploader.overlay.me.heroes');
    // The Menu tab: the signed-in player in the picked mode, and the patch's heroes in it
    Route::get('me/summary', [OverlayController::class, 'mySummary'])->middleware('uploader.token')->name('api.uploader.overlay.me.summary');
    Route::get('meta', [OverlayController::class, 'meta'])->name('api.uploader.overlay.meta');
    // The signed-in player's side of a finished match: MMR, rank progress, talents, and their stats beside their usual
    Route::get('me/match/{replayID}', [OverlayController::class, 'myMatch'])->middleware('uploader.token')
        ->whereNumber('replayID')
        ->name('api.uploader.overlay.me.match');
    Route::get('talents', [OverlayController::class, 'talents'])->name('api.uploader.overlay.talents');
    Route::get('match/{replayID}', [MatchController::class, 'show'])
        ->whereNumber('replayID')
        ->name('api.uploader.overlay.match');
});

/*
| Loading-screen samples from the uploader's opt-in rank reader (its "Ranks"
| build), only while that reader is being built. Private storage, strict
| throttle; RANK_SAMPLES_COLLECT=false turns collection off.
*/

Route::post('rank-samples', [RankSampleController::class, 'store'])
    ->middleware('throttle:rank-samples')
    ->name('api.external.rank-samples');

// The same for the overlay's draft reader (DraftSampleService); DRAFT_SAMPLES_COLLECT=false turns it off.
Route::post('draft-samples', [DraftSampleController::class, 'store'])
    ->middleware('throttle:draft-samples')
    ->name('api.external.draft-samples');

/*
| Real ranks from the uploader's opt-in rank reader, for a replay already on the
| site. Only a released build's signed request is taken (VerifyUploaderSignature).
*/

Route::post('ranks', [RealRankController::class, 'store'])
    ->middleware(['throttle:ranks', 'uploader.signed'])
    ->name('api.external.ranks');
