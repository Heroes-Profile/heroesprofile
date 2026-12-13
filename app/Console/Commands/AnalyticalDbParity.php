<?php

namespace App\Console\Commands;

use App\Http\Controllers\BattletagSearchController;
use App\Http\Controllers\Global as GlobalControllers;
use App\Http\Controllers\MatchSearchController;
use App\Http\Controllers\SingleMatchController;
use App\Http\Controllers\Tools\ActivityGraphsController;
use App\Http\Controllers\V1\Player as V1Player;
use App\Http\Controllers\V2\Player;
use App\Http\Controllers\XalatathRecapController;
use App\Models\GameType;
use App\Models\Map;
use App\Models\Replay;
use App\Models\SeasonGameVersion;
use App\Parity\Legacy;
use App\Services\AnalyticsReplayService;
use App\Services\AnalyticsService;
use App\Services\Api\RealRankService;
use App\Services\Api\ReplayIndexService;
use App\Services\Api\ReplayUploadService;
use App\Services\GlobalDataService;
use App\Services\PlayerLobbyStatsService;
use App\Services\PlayerMmrService;
use App\Support\AnalyticalDb;
use Carbon\Carbon;
use Illuminate\Cache\CacheManager;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends the same requests through the pre-port controllers (App\Parity\Legacy, MySQL) and the current ones
 * (analyticaldb) and compares the answers. Run where both databases are reachable; it only reads.
 *
 * Not covered: MatchPredictionGameController and RandomizeMeController pick games at random, so two runs never match.
 */
class AnalyticalDbParity extends Command
{
    protected $signature = 'analyticaldb:parity
        {--player=* : blizz_id:region, repeatable}
        {--auto : add players picked by game count (new, ~100, ~2000, the most, a pre-2020 one, one with a banned-account game)}
        {--no-globals : skip the global pages}
        {--only= : case names containing this text}
        {--hero=Abathur : the hero for the global pages that take one}
        {--patch= : patch for the global pages (default: the newest)}
        {--out= : write the full report (JSON) here}
        {--raw : with --out, keep both answers of every case that differs}';

    protected $description = 'Compare the MySQL (pre-port) and analyticaldb answers of the ported pages';

    private const ALL_GAME_TYPES = ['qm', 'ud', 'hl', 'tl', 'sl', 'ar'];

    // a rounded value (2 decimals) may land 0.01 apart when sums are added in another order
    private const ROUNDING = 0.0100001;

    private array $report = [];

    public function handle(): int
    {
        // Current code without production caching too, so both sides answer from their database
        app()->instance(GlobalDataService::class, new class extends GlobalDataService
        {
            public function usesProductionCaching(): bool
            {
                return false;
            }
        });

        $players = $this->players();
        if ($players === [] && $this->option('no-globals')) {
            $this->error('Nothing to compare: give --player or --auto, or leave the global pages on.');

            return self::FAILURE;
        }

        $cases = [];
        foreach ($players as $player) {
            $cases = array_merge($cases, $this->playerCases($player));
        }
        if (! $this->option('no-globals')) {
            $cases = array_merge($cases, $this->globalCases());
        }
        if ($only = $this->option('only')) {
            $cases = array_values(array_filter($cases, fn ($case) => str_contains($case['name'], $only)));
        }

        $totals = ['match' => 0, 'rounding' => 0, 'order' => 0, 'different' => 0, 'error' => 0];
        foreach ($cases as $case) {
            $result = $this->runCase($case);
            $totals[$result['status']]++;
            $this->report[] = $result;
            $line = str_pad($result['status'], 10).$case['name'].($result['seconds'] ? sprintf('  (old %.1fs, new %.1fs)', ...$result['seconds']) : '');
            match ($result['status']) {
                'match', 'rounding' => $this->line($line),
                'order' => $this->comment($line),
                default => $this->error($line),
            };
            foreach (array_slice($result['differences'], 0, 6) as $difference) {
                $this->line('            '.$difference);
            }
        }

        $this->newLine();
        $this->info(collect($totals)->map(fn ($count, $status) => "{$status} {$count}")->implode(', '));
        if ($out = $this->option('out')) {
            file_put_contents($out, json_encode(['players' => $players, 'totals' => $totals, 'cases' => $this->report], JSON_PRETTY_PRINT));
            $this->info("Report written to {$out}");
        }

        return $totals['different'] + $totals['error'] === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** [blizz_id, region, battletag] for --player and --auto */
    private function players(): array
    {
        $keys = [];
        foreach ($this->option('player') as $value) {
            [$blizzId, $region] = array_map('intval', explode(':', $value) + [1 => 1]);
            $keys["{$blizzId}:{$region}"] = [$blizzId, $region, 'given'];
        }
        if ($this->option('auto')) {
            foreach ($this->autoPlayers() as [$blizzId, $region, $why]) {
                $keys["{$blizzId}:{$region}"] ??= [$blizzId, $region, $why];
            }
        }

        $players = [];
        foreach ($keys as [$blizzId, $region, $why]) {
            $battletag = DB::table('battletags')->where('blizz_id', $blizzId)->where('region', $region)
                ->orderByDesc('latest_game')->value('battletag');
            if ($battletag) {
                $players[] = ['blizz_id' => $blizzId, 'region' => $region, 'battletag' => $battletag, 'why' => $why];
            } else {
                $this->warn("No battletag for {$blizzId}:{$region}, skipped");
            }
        }

        return $players;
    }

    /** Players from recent games, by game count; each read is bounded so none scans hp.games */
    private function autoPlayers(): array
    {
        $newest = (int) AnalyticalDb::rows('SELECT max(replay_id) AS id FROM hp.games')->first()->id;
        $recent = AnalyticalDb::rows('SELECT DISTINCT blizz_id, region FROM hp.games WHERE replay_id > '.($newest - 20000).' LIMIT 3000');
        $counts = $recent->isEmpty() ? collect() : AnalyticalDb::rows('SELECT blizz_id, region, count() AS games FROM hp.games
            WHERE blizz_id IN ('.AnalyticalDb::ints($recent->pluck('blizz_id')->all()).') GROUP BY blizz_id, region')
            ->sortBy(fn ($row) => (int) $row->games)->values();

        $picks = [];
        $closest = fn ($target) => $counts->sortBy(fn ($row) => abs((int) $row->games - $target))->first();
        if ($counts->isNotEmpty()) {
            $picks[] = [$counts->first(), 'fewest games'];
            $picks[] = [$closest(100), '~100 games'];
            $picks[] = [$closest(2000), '~2000 games'];
            $picks[] = [$counts->last(), 'most games'];
        }
        $old = AnalyticalDb::rows('SELECT blizz_id, region FROM hp.games WHERE replay_id < 5000000 AND time_on_fire IS NULL LIMIT 1')->first();
        if ($old) {
            $picks[] = [$old, 'pre-2020, NULL stats'];
        }
        $banned = AnalyticalDb::rows('SELECT blizz_id, region FROM hp.games WHERE replay_id > '.($newest - 2000000).' AND has_banned = 1 LIMIT 1')->first();
        if ($banned) {
            $picks[] = [$banned, 'in a banned-account game'];
        }

        return array_map(fn ($pick) => [(int) $pick[0]->blizz_id, (int) $pick[0]->region, $pick[1]], array_filter($picks, fn ($pick) => $pick[0]));
    }

    private function playerCases(array $player): array
    {
        $base = ['battletag' => $player['battletag'], 'blizz_id' => $player['blizz_id'], 'region' => $player['region'],
            'game_type' => self::ALL_GAME_TYPES, 'season' => null];
        $where = 'blizz_id = '.$player['blizz_id'].' AND region = '.$player['region'].' AND game_type != 0';
        $topHero = AnalyticalDb::rows("SELECT hero FROM hp.games WHERE {$where} GROUP BY hero ORDER BY count() DESC LIMIT 1")->first()?->hero;
        $topMapId = AnalyticalDb::rows("SELECT game_map FROM hp.games WHERE {$where} GROUP BY game_map ORDER BY count() DESC LIMIT 1")->first()?->game_map;
        $heroName = $topHero ? DB::table('heroes')->where('id', $topHero)->value('name') : null;
        $mapName = $topMapId ? DB::table('maps')->where('map_id', $topMapId)->value('name') : null;
        $latestReplay = AnalyticalDb::rows("SELECT replay_id FROM hp.games WHERE {$where} ORDER BY game_date DESC LIMIT 1")->first()?->replay_id;

        $who = $player['battletag'].' ('.$player['why'].')';
        $case = fn ($name, $controller, $method, $params) => [
            'name' => "{$who}: {$name}", 'old' => [Legacy\V2\Player::class, $controller, $method], 'new' => [Player::class, $controller, $method],
            'params' => $params + $base,
        ];

        $cases = [
            $case('profile', 'PlayerController', 'getPlayerData', []),
            $case('match history', 'PlayerMatchHistory', 'getData', ['pagination_page' => 1]),
            $case('match history page 2', 'PlayerMatchHistory', 'getData', ['pagination_page' => 2]),
            $case('party', 'PlayerPartyController', 'getPartyData', []),
            $case('matchups', 'PlayerMatchupsController', 'getMatchupData', []),
            $case('friends', 'FriendFoeController', 'getFriendFoeData', ['type' => 'friend']),
            $case('enemies', 'FriendFoeController', 'getFriendFoeData', ['type' => 'enemy']),
            $case('awards', 'PlayerAwardsController', 'getData', []),
            $case('heroes', 'PlayerHeroesMapsRolesController', 'getData', ['type' => 'all', 'page' => 'hero', 'minimumgames' => 0]),
            $case('roles', 'PlayerHeroesMapsRolesController', 'getData', ['type' => 'all', 'page' => 'role', 'minimumgames' => 0]),
            $case('maps', 'PlayerHeroesMapsRolesController', 'getData', ['type' => 'all', 'page' => 'map', 'minimumgames' => 0]),
            $case('role Support', 'PlayerHeroesMapsRolesController', 'getData', ['type' => 'single', 'page' => 'role', 'role' => 'Support']),
            $case('talent build heroes', 'PlayerTalentsController', 'getPlayerTalentBuildHeroes', []),
            $case('mmr player sl', 'PlayerMMRController', 'getData', ['type' => 'Player', 'game_type' => ['sl']]),
            $case('mmr player qm', 'PlayerMMRController', 'getData', ['type' => 'Player', 'game_type' => ['qm']]),
            $case('mmr role Healer sl', 'PlayerMMRController', 'getData', ['type' => 'Role', 'role' => 'Healer', 'game_type' => ['sl']]),
        ];
        if ($heroName) {
            $cases[] = $case("hero {$heroName}", 'PlayerHeroesMapsRolesController', 'getData', ['type' => 'single', 'page' => 'hero', 'hero' => $heroName]);
            $cases[] = $case("talents {$heroName}", 'PlayerTalentsController', 'getPlayerTalentData', ['hero' => $heroName]);
            $cases[] = $case("talent build {$heroName}", 'PlayerTalentsController', 'getPlayerTalentBuildHero', ['hero' => $heroName]);
            $cases[] = $case("mmr hero {$heroName} sl", 'PlayerMMRController', 'getData', ['type' => 'Hero', 'hero' => $topHero, 'game_type' => ['sl']]);
        }
        if ($mapName) {
            $cases[] = $case("map {$mapName}", 'PlayerHeroesMapsRolesController', 'getData', ['type' => 'single', 'page' => 'map', 'game_map' => $mapName]);
            $cases[] = $case("mmr map {$mapName} sl", 'PlayerMMRController', 'getData', ['type' => 'Map', 'map' => $mapName, 'game_type' => ['sl']]);
        }
        if ($latestReplay) {
            $cases[] = $case('match details', 'PlayerMatchHistory', 'getMatchDetails', ['replayIDs' => [$latestReplay]]);
            $cases[] = ['name' => "{$who}: single match {$latestReplay}", 'old' => [Legacy::class, 'SingleMatchController', 'getData'],
                'new' => [null, SingleMatchController::class, 'getData'], 'params' => ['replayID' => $latestReplay]];
            $cases[] = ['name' => "{$who}: mmr status {$latestReplay}", 'old' => [Legacy::class, 'SingleMatchController', 'getMmrStatus'],
                'new' => [null, SingleMatchController::class, 'getMmrStatus'], 'params' => ['replayID' => $latestReplay]];
        }
        $cases[] = ['name' => "{$who}: match search with them", 'old' => [Legacy::class, 'MatchSearchController', 'getData'],
            'new' => [null, MatchSearchController::class, 'getData'],
            'params' => ['game_type' => ['qm', 'sl', 'ar'], 'players' => [['blizz_id' => $player['blizz_id'], 'region' => $player['region']]]]];
        $cases = array_merge($cases, $this->v1Cases($player, $base, $who, $heroName, $mapName, $latestReplay));
        // Leaderboard season counts: master_games_played_data(_groups) vs hp.games by CalculateLeaderboards' rule
        $season = app(GlobalDataService::class)->getDefaultSeason();
        $seasonEnd = DB::table('season_dates')->where('id', $season)->value('end_date');
        $playerType = app(GlobalDataService::class)->getMMRTypeValue('player');
        foreach (['sl' => 5, 'qm' => 1] as $short => $gameType) {
            foreach (['all' => null, 'solo' => [0, 1]] as $group => $stacks) {
                $params = ['blizz_id' => $player['blizz_id'], 'region' => $player['region'], 'season' => $season, 'game_type' => $gameType, 'stacks' => $stacks];
                $cases[] = ['name' => "{$who}: leaderboard season games {$short} {$group}", 'params' => $params,
                    'old' => function ($p) use ($playerType) {
                        $row = DB::table($p['stacks'] === null ? 'master_games_played_data' : 'master_games_played_data_groups')
                            ->where('type_value', $playerType)->whereIn('stack_size', $p['stacks'] ?? [0])->where('season', $p['season'])
                            ->where('game_type', $p['game_type'])->where('blizz_id', $p['blizz_id'])->where('region', $p['region'])
                            ->selectRaw('SUM(win_leaderboard) AS wins, SUM(loss_leaderboard) AS losses, SUM(games_played_leaderboard) AS games')->first();

                        return ['wins' => (int) $row->wins, 'losses' => (int) $row->losses, 'games' => (int) $row->games];
                    },
                    'new' => function ($p) use ($seasonEnd) {
                        $row = AnalyticalDb::rows('SELECT countIf(winner = 1) AS wins, countIf(winner != 1) AS losses, count() AS games FROM hp.games
                            WHERE season = '.(int) $p['season'].' AND game_type = '.(int) $p['game_type']." AND is_duplicate = 0 AND date_added < '".$seasonEnd."'"
                            .($p['stacks'] === null ? '' : ' AND stack_size IN ('.AnalyticalDb::ints($p['stacks']).')')
                            .' AND blizz_id = '.(int) $p['blizz_id'].' AND region = '.(int) $p['region'])->first();

                        return ['wins' => (int) $row->wins, 'losses' => (int) $row->losses, 'games' => (int) $row->games];
                    }];
            }
        }
        $cases[] = ['name' => "{$who}: battletag search", 'old' => [Legacy::class, 'BattletagSearchController', 'battletagSearch'],
            'new' => [null, BattletagSearchController::class, 'battletagSearch'], 'params' => ['userinput' => $player['battletag']]];

        return array_merge($cases, $this->playerServiceCases($player, $who, $latestReplay));
    }

    /** Services and pages outside the player controllers that read a player's games: Analytics, pre-match, the API's MMR, the Xal'atath recap */
    private function playerServiceCases(array $player, string $who, $latestReplay): array
    {
        $blizzId = $player['blizz_id'];
        $region = $player['region'];
        $case = fn ($name, $params, $old, $new) => ['name' => "{$who}: {$name}", 'params' => $params, 'old' => $old, 'new' => $new];
        $noFilters = ['game_types' => [], 'maps' => [], 'hero' => 0];

        // Analytics: only the game lookups; nothing here reaches BigQuery or queues a parse
        $cases = [
            $case('analytics season games', [],
                fn () => app(Legacy\AnalyticsService::class)->seasonGameIds($blizzId, $region),
                fn () => $this->invoke(app(AnalyticsService::class), 'seasonGames', $blizzId, $region)),
            $case('analytics status', [],
                fn () => app(Legacy\AnalyticsService::class)->status($blizzId, $region),
                fn () => app(AnalyticsService::class)->status($blizzId, $region)),
            $case('analytics games', $noFilters,
                fn ($p) => app(Legacy\AnalyticsReplayService::class)->games($blizzId, $region, $p),
                fn ($p) => app(AnalyticsReplayService::class)->games($blizzId, $region, $p)),
        ];
        if ($latestReplay) {
            $cases[] = $case("analytics game {$latestReplay}", ['replayID' => $latestReplay],
                fn ($p) => app(Legacy\AnalyticsReplayService::class)->game($blizzId, $region, $p['replayID']),
                fn ($p) => app(AnalyticsReplayService::class)->game($blizzId, $region, $p['replayID']));
        }

        // Pre-match recent form; the current service caches, so it runs on an empty cache
        $lobby = collect([(object) ['blizz_id' => $blizzId, 'region' => $region]]);
        $cases[] = $case('pre-match recent games', [],
            fn () => app(Legacy\PlayerLobbyStatsService::class)->recentGames($lobby),
            fn () => $this->uncached(fn () => app(PlayerLobbyStatsService::class)->recentGames($lobby)));

        $recent = fn ($class) => fn () => collect([1, 2, 3, 4, 5, 6])
            ->mapWithKeys(fn ($type) => [$type => $this->invoke(app($class), 'recentGames', $type, $blizzId, $region)])->all();
        $cases[] = $case('api mmr recent games', [], $recent(Legacy\PlayerMmrService::class), $recent(PlayerMmrService::class));

        // The recap card's reads, per page mode, for this player as if signed in
        $user = (object) ['blizz_id' => $blizzId, 'region' => $region];
        $startsAt = Carbon::parse(config('global.xalatath_event.starts_at'));
        $endsAt = app(GlobalDataService::class)->getXalatathEventEndsAt() ?? now();
        $recap = fn ($class) => fn () => [
            'faced' => $this->invoke(app($class), 'facedXalatath', $user, $startsAt, $endsAt),
            'views' => collect(['all' => null, '1' => 1, '5' => 5, '6' => 6])
                ->map(fn ($gameType) => $this->invoke(app($class), 'contributionView', $user, $startsAt, $endsAt, $gameType))->all(),
        ];
        $cases[] = $case('xalatath recap', ['starts_at' => $startsAt->toDateTimeString(), 'ends_at' => $endsAt->toDateTimeString()],
            $recap(Legacy\XalatathRecapController::class), $recap(XalatathRecapController::class));

        return $cases;
    }

    /**
     * The v1 controllers (production and the old design) through methods that don't read persisted caches. The v1
     * profile always uses profile_page, so its totals are compared through calculateProfile() without saving.
     */
    private function v1Cases(array $player, array $base, string $who, ?string $heroName, ?string $mapName, $latestReplay): array
    {
        $case = fn ($name, $controller, $method, $params = []) => ['name' => "{$who}: v1 {$name}",
            'old' => [Legacy\V1\Player::class, $controller, $method], 'new' => [V1Player::class, $controller, $method], 'params' => $params + $base];
        $sl = ['game_type' => ['sl']];

        $profile = function ($name, $gameType, $seasons = [], $start = null, $end = null) use ($player, $who) {
            $run = fn ($class) => function () use ($class, $player, $gameType, $seasons, $start, $end) {
                $method = new \ReflectionMethod($class, 'calculateProfile');

                return $method->invoke(app($class), $player['blizz_id'], $player['region'], $gameType, $seasons, null, $start, $end, false)?->getAttributes();
            };

            return ['name' => "{$who}: v1 profile {$name}", 'params' => compact('gameType', 'seasons', 'start', 'end'),
                'old' => $run(Legacy\V1\Player\PlayerController::class), 'new' => $run(V1Player\PlayerController::class)];
        };

        $cases = [
            $profile('all', null),
            $profile('sl', 5),
            $profile('qm + sl', [1, 5]),
            $profile('2025', null, [], '2025-01-01', '2025-12-31'),
            $case('heroes all', 'PlayerHeroesMapsRolesController', 'executeGetData', ['type' => 'all', 'page' => 'hero', 'minimumgames' => 0]),
            $case('roles all', 'PlayerHeroesMapsRolesController', 'executeGetData', ['type' => 'all', 'page' => 'role', 'minimumgames' => 0]),
            $case('maps all', 'PlayerHeroesMapsRolesController', 'executeGetData', ['type' => 'all', 'page' => 'map', 'minimumgames' => 0]),
            $case('role Support', 'PlayerHeroesMapsRolesController', 'executeGetData', ['type' => 'single', 'page' => 'role', 'role' => 'Support']),
            $case('party sl', 'PlayerPartyController', 'executePartyData', $sl),
            $case('party all', 'PlayerPartyController', 'executePartyData'),
            $case('matchups sl', 'PlayerMatchupsController', 'executeMatchupData', $sl),
            $case('matchups all', 'PlayerMatchupsController', 'executeMatchupData'),
            $case('friends', 'FriendFoeController', 'executeFriendFoeData', ['type' => 'friend']),
            $case('enemies sl', 'FriendFoeController', 'executeFriendFoeData', ['type' => 'enemy'] + $sl),
            $case('award games', 'PlayerAwardsController', 'getAwardGames', ['pagination_page' => 1, 'per_page' => 100]),
            $case('awards', 'PlayerAwardsController', 'executeGetData'),
            $case('mmr player sl', 'PlayerMMRController', 'getData', ['type' => 'Player'] + $sl),
            $case('talent heroes', 'PlayerTalentsController', 'getPlayerTalentBuildHeroes'),
            $case('match history sl', 'PlayerMatchHistory', 'executeGetData', ['pagination_page' => 1] + $sl),
        ];
        if ($heroName) {
            $cases[] = $case("hero {$heroName}", 'PlayerHeroesMapsRolesController', 'executeGetData', ['type' => 'single', 'page' => 'hero', 'hero' => $heroName]);
            $cases[] = $case("talents {$heroName}", 'PlayerTalentsController', 'getPlayerTalentData', ['hero' => $heroName]);
        }
        if ($mapName) {
            $cases[] = $case("map {$mapName}", 'PlayerHeroesMapsRolesController', 'executeGetData', ['type' => 'single', 'page' => 'map', 'game_map' => $mapName]);
        }
        if ($latestReplay) {
            $cases[] = $case('match details', 'PlayerMatchHistory', 'getMatchDetails', ['replayIDs' => [$latestReplay]]);
        }

        return $cases;
    }

    private function globalCases(): array
    {
        $version = $this->option('patch') ?: DB::table('season_game_versions')->orderByDesc('id')->value('game_version');
        $hero = $this->option('hero');
        $base = ['timeframe_type' => 'minor', 'timeframe' => [$version], 'game_type' => ['sl'], 'region' => null, 'statfilter' => 'win_rate',
            'hero_level' => null, 'role' => null, 'game_map' => null, 'league_tier' => null, 'hero_league_tier' => null,
            'role_league_tier' => null, 'mirror' => 0];
        $case = fn ($name, $controller, $method, $params = []) => ['name' => "global {$name} ({$version})",
            'old' => [Legacy::class, "Global\\{$controller}", $method], 'new' => [GlobalControllers::class, $controller, $method], 'params' => $params + $base];

        // Old: the global_hero_change table (one unfiltered patch + game type); new: the previous patch with the same filters
        $change = fn ($namespace, $controller) => fn ($p) => collect($this->answer([$namespace, $controller, 'executeGlobalHeroData'], $p)['data'] ?? [])
            ->pluck('win_rate_change', 'name')->all();

        // Hero Overview, the patch and the two before it. The MySQL hero_patch_* tables' backfill never finished, so older
        // patches may legitimately differ from hp.hero_patch_*
        $versionId = DB::table('season_game_versions')->where('game_version', $version)->value('id');
        $overview = DB::table('season_game_versions')->where('id', '<=', $versionId)->orderByDesc('id')->limit(3)->pluck('game_version')
            ->map(fn ($patch) => ['name' => "global hero overview {$hero} ({$patch})", 'params' => ['hero' => $hero, 'game_type' => ['sl'],
                'timeframe_type' => 'minor', 'timeframe' => [$patch]],
                'old' => [Legacy::class, 'Global\\GlobalHeroOverviewController', 'getData'], 'new' => [GlobalControllers::class, 'GlobalHeroOverviewController', 'getData']])
            ->all();

        return [
            $case('hero sl', 'GlobalHeroStatsController', 'executeGlobalHeroData'),
            $case('hero qm', 'GlobalHeroStatsController', 'executeGlobalHeroData', ['game_type' => ['qm']]),
            $case('hero sl kills', 'GlobalHeroStatsController', 'executeGlobalHeroData', ['statfilter' => 'kills']),
            $case('hero sl NA Cursed Hollow', 'GlobalHeroStatsController', 'executeGlobalHeroData', ['region' => ['NA'], 'game_map' => ['Cursed Hollow']]),
            $case('hero sl ban phases', 'GlobalHeroStatsController', 'executeGlobalHeroData', ['ban_phases' => 1]),
            $case('hero sl league tier 6', 'GlobalHeroStatsController', 'executeGlobalHeroData', ['league_tier' => [6]]),
            $case("talents {$hero}", 'GlobalTalentStatsController', 'executeGlobalHeroTalentData', ['hero' => $hero]),
            $case("talent builds {$hero} popular", 'GlobalTalentStatsController', 'executeGlobalHeroTalentBuildData', ['hero' => $hero, 'talentbuildtype' => 'Popular']),
            $case("talent builds {$hero} hp", 'GlobalTalentStatsController', 'executeGlobalHeroTalentBuildData', ['hero' => $hero, 'talentbuildtype' => 'HP Algorithm']),
            $case("talent builder {$hero}", 'GlobalTalentBuilderController', 'executeTalentBuilderData', ['hero' => $hero, 'selectedtalents' => []]),
            $case("hero maps {$hero}", 'GlobalHeroMapStatsController', 'executeHeroStatMapData', ['hero' => $hero]),
            $case('all heroes maps', 'GlobalHeroMapStatsController', 'executeAllHeroesMapData'),
            $case("matchups {$hero}", 'GlobalHeroMatchupStatsController', 'executeHeroMatchupData', ['hero' => $hero]),
            $case("matchup talents {$hero} with Auriel", 'GlobalHeroMatchupsTalentsController', 'executeHeroMatchupsTalentsData',
                ['hero' => $hero, 'ally_enemy' => 'Auriel', 'type' => 'Ally', 'talent_view' => 'hero']),
            $case("matchup talents {$hero} vs Auriel", 'GlobalHeroMatchupsTalentsController', 'executeHeroMatchupsTalentsData',
                ['hero' => $hero, 'ally_enemy' => 'Auriel', 'type' => 'Enemy', 'talent_view' => 'ally_enemy']),
            $case('compositions', 'GlobalCompositionsController', 'executeCompositionsData', ['minimum_games' => 0]),
            $case('composition 1 heroes', 'GlobalCompositionsController', 'executeTopHeroData', ['minimum_games' => 0, 'composition_id' => 1]),
            $case("draft {$hero}", 'GlobalDraftController', 'executeDraftData', ['hero' => $hero]),
            $case('drafter draft order', 'GlobalDrafterController', 'executeDraftOrderData'),
            $case('drafter compositions', 'GlobalDrafterController', 'executeCompositionData'),
            $case('party 5 solo vs 5 solo', 'GlobalPartyStatsController', 'executePartyStats', ['teamoneparty' => '00005', 'teamtwoparty' => '00005']),
            $case('party all', 'GlobalPartyStatsController', 'executePartyStats'),
            // By real Storm League rank (rank_source sl): the calculator's *_real_rank tables vs hp.games with hp.real_ranks
            $case('hero sl real rank', 'GlobalHeroStatsController', 'executeGlobalHeroData', ['rank_source' => 'sl', 'sl_rank' => null]),
            $case('hero sl real rank diamond master', 'GlobalHeroStatsController', 'executeGlobalHeroData', ['rank_source' => 'sl', 'sl_rank' => ['diamond', 'master']]),
            $case('hero sl real rank kills ban phases', 'GlobalHeroStatsController', 'executeGlobalHeroData', ['rank_source' => 'sl', 'sl_rank' => ['gold'], 'statfilter' => 'kills', 'ban_phases' => 1]),
            $case("talents {$hero} sl real rank", 'GlobalTalentStatsController', 'executeGlobalHeroTalentData', ['hero' => $hero, 'rank_source' => 'sl', 'sl_rank' => null]),
            $case("talent builds {$hero} popular sl real rank", 'GlobalTalentStatsController', 'executeGlobalHeroTalentBuildData', ['hero' => $hero, 'talentbuildtype' => 'Popular', 'rank_source' => 'sl', 'sl_rank' => null]),
            $case("draft {$hero} sl real rank", 'GlobalDraftController', 'executeDraftData', ['hero' => $hero, 'rank_source' => 'sl', 'sl_rank' => null]),
            ['name' => "global hero sl win rate change ({$version})", 'params' => $base, 'old' => $change(Legacy::class, 'Global\\GlobalHeroStatsController'), 'new' => $change(GlobalControllers::class, 'GlobalHeroStatsController')],
            ...$overview,
            ...$this->matchCases(),
        ];
    }

    /** The API's replay index, and a recent Storm League game's bans and draft */
    private function matchCases(): array
    {
        $newest = (int) AnalyticalDb::rows('SELECT replay_id FROM hp.games ORDER BY replay_id DESC LIMIT 1')->first()?->replay_id;
        $sl = (int) AnalyticalDb::rows('SELECT replay_id FROM hp.games WHERE replay_id > '.($newest - 50000)
            .' AND game_type = 5 AND length(draft_order) = 16 ORDER BY replay_id DESC LIMIT 1')->first()?->replay_id;
        $search = fn ($name, $params) => ['name' => "match search {$name}", 'params' => $params,
            'old' => [Legacy::class, 'MatchSearchController', 'getData'], 'new' => [null, MatchSearchController::class, 'getData']];
        $index = fn ($name, $params) => ['name' => "replay index {$name}", 'params' => $params,
            'old' => fn ($p) => app(Legacy\ReplayIndexService::class)->page($p), 'new' => fn ($p) => app(ReplayIndexService::class)->page($p)];

        return [
            $search('default', ['game_type' => ['qm', 'sl', 'ar']]),
            $search('sl Abathur and Auriel', ['game_type' => ['sl'], 'heroes' => [1, 2], 'heroes_match' => 'all']),
            $search('sl player rating 2400+', ['game_type' => ['sl'], 'player_mmr_min' => 2400]),
            $search('sl master', ['game_type' => ['sl'], 'player_rank' => [6]]),
            $index('newest 3000', ['after' => $newest - 3000]),
            $index('newest 3000 sl', ['after' => $newest - 3000, 'game_type' => ['sl']]),
            ['name' => "bans {$sl}", 'params' => ['replayID' => $sl],
                'old' => fn ($p) => app(Legacy\GlobalData::class)->getReplayBans($p['replayID']), 'new' => fn ($p) => app(GlobalDataService::class)->getReplayBans($p['replayID'])],
            ['name' => "draft {$sl}", 'params' => ['replayID' => $sl],
                'old' => fn ($p) => app(Legacy\GlobalData::class)->getReplayDraftOrder($p['replayID']), 'new' => fn ($p) => app(GlobalDataService::class)->getReplayDraftOrder($p['replayID'])],
            ...$this->gameLookupCases($newest, $sl ?: $newest),
        ];
    }

    /**
     * One game's lookups outside the pages (the Storm League game, or the newest when there's none): Analytics, real rank,
     * downloads, the uploader's duplicate check, and the
     * Activity Graphs player count for the newest game's month. Where the lookup sits inside a method that also reads
     * BigQuery, a file or the bucket, the new side runs the ported lines on their own.
     */
    private function gameLookupCases(int $newest, int $game): array
    {
        $case = fn ($name, $old, $new) => ['name' => "{$name} {$game}", 'params' => ['replayID' => $game], 'old' => $old, 'new' => $new];
        $sorted = fn (array $values) => collect($values)->sort()->values()->all();

        $cases = [
            $case('analytics season game', fn ($p) => app(Legacy\AnalyticsReplayService::class)->isSeasonGame($p['replayID']),
                fn ($p) => app(AnalyticsReplayService::class)->isSeasonGame($p['replayID'])),
            // AnalyticsPerformanceService::build()
            $case('analytics performance game', function ($p) use ($sorted) {
                $lookup = app(Legacy\AnalyticsPerformanceService::class)->game($p['replayID']);

                return ['replay' => $lookup['replay'], 'heroes' => $sorted($lookup['heroes'])];
            }, function ($p) use ($sorted) {
                $replay = AnalyticalDb::rows("SELECT toString(game_date) AS game_date, game_map, game_version_id FROM hp.games WHERE replay_id = {$p['replayID']} LIMIT 1")->first();
                if ($replay) {
                    $replay->game_version = SeasonGameVersion::whereKey($replay->game_version_id)->value('game_version');
                    unset($replay->game_version_id);
                }
                $heroes = AnalyticalDb::rows("SELECT DISTINCT hero FROM hp.games WHERE replay_id = {$p['replayID']}")->map(fn ($row) => (int) $row->hero)->all();

                return ['replay' => $replay, 'heroes' => $sorted($heroes)];
            }),
            // AnalyticsReplayService::replay() and trim()
            $case('analytics viewer game', function ($p) {
                $legacy = app(Legacy\AnalyticsReplayService::class);
                [$replay, $rows] = $legacy->trimRows($p['replayID']);

                return ['region' => $legacy->region($p['replayID']), 'replay' => $replay, 'players' => $rows];
            }, function ($p) {
                $players = AnalyticalDb::rows("SELECT toString(game_date) AS game_date, game_type, game_map, blizz_id, hero, team, winner, battletag AS player_id
                    FROM hp.games WHERE replay_id = {$p['replayID']}");
                $replay = $players->first();
                $names = DB::connection('heroesprofile')->table('battletags')->whereIn('player_id', $players->pluck('player_id')->all())
                    ->get(['player_id', 'battletag', 'opt_out'])->keyBy('player_id');

                return [
                    'region' => AnalyticalDb::gameValue($p['replayID'], 'region'),
                    'replay' => $replay ? ['game_date' => $replay->game_date, 'game_type' => $replay->game_type, 'game_map' => $replay->game_map] : null,
                    'players' => $players->map(fn ($row) => ['blizz_id' => $row->blizz_id, 'hero' => $row->hero, 'team' => $row->team, 'winner' => $row->winner,
                        'battletag' => $names->get($row->player_id)?->battletag, 'opt_out' => $names->get($row->player_id)?->opt_out])->keyBy('blizz_id'),
                ];
            }),
            $case('real rank players and date', fn ($p) => $this->realRank(app(Legacy\RealRankService::class), $p['replayID']),
                fn ($p) => $this->realRank(app(RealRankService::class), $p['replayID'])),
            // ReplayDownloadService::download() and SiteReplayDownloadService::standardReplay() share the line
            $case('replay download date_added', fn ($p) => Replay::where('replayID', $p['replayID'])->value('date_added'),
                fn ($p) => AnalyticalDb::gameValue($p['replayID'], 'toString(date_added)')),
        ];

        // The game as the uploader's parse would describe it, so both checks find it
        $rows = AnalyticalDb::rows("SELECT blizz_id, region, toString(game_date) AS game_date, game_length, game_type, game_map FROM hp.games WHERE replay_id = $game");
        if ($first = $rows->first()) {
            $parsed = [
                'players' => $rows->map(fn ($row) => ['blizz_id' => (int) $row->blizz_id, 'region' => (int) $row->region])->all(),
                'game_date' => $first->game_date,
                'length' => (int) $first->game_length,
                'game_mode' => GameType::where('type_id', $first->game_type)->value('name'),
                'map' => Map::where('map_id', $first->game_map)->value('name'),
            ];
            $cases[] = $case('upload same game check', fn () => $this->invoke(app(Legacy\ReplayUploadService::class), 'sameGameReplayID', $parsed),
                fn () => $this->invoke(app(ReplayUploadService::class), 'sameGameReplayID', $parsed));
        }

        $date = AnalyticalDb::gameValue($newest, 'toString(game_date)');
        if ($date) {
            $month = Carbon::parse($date);
            $players = fn ($class, $gameType, $region) => fn () => $this->invoke(app($class), 'queryUniquePlayers',
                $month->copy()->startOfMonth(), $month->copy()->endOfMonth(), $gameType, $region);
            foreach (['all' => [null, null], 'sl' => [[5], null], 'qm NA' => [[1], [1]]] as $name => [$gameType, $region]) {
                $cases[] = ['name' => "activity graph players {$name} ".$month->format('Y-m'), 'params' => compact('gameType', 'region'),
                    'old' => $players(Legacy\Tools\ActivityGraphsController::class, $gameType, $region),
                    'new' => $players(ActivityGraphsController::class, $gameType, $region)];
            }
        }

        return $cases;
    }

    /** RealRankService's replay players and game date */
    private function realRank(object $service, int $replayID): array
    {
        return ['players' => $this->invoke($service, 'replayPlayers', $replayID), 'game_date' => $this->invoke($service, 'gameDate', $replayID)?->toDateTimeString()];
    }

    /** A private method's answer, for a part compared on its own */
    private function invoke(object $object, string $method, mixed ...$args): mixed
    {
        return (new \ReflectionMethod($object, $method))->invoke($object, ...$args);
    }

    /** Runs $call on an empty cache of its own, so a service that caches neither reads nor fills the real one */
    private function uncached(\Closure $call): mixed
    {
        $cache = Cache::getFacadeRoot();
        Cache::swap(new class(app()) extends CacheManager
        {
            public function getDefaultDriver()
            {
                return 'array';
            }
        });
        try {
            return $call();
        } finally {
            Cache::swap($cache);
        }
    }

    private function runCase(array $case): array
    {
        $result = ['name' => $case['name'], 'params' => $case['params'], 'status' => 'match', 'seconds' => null, 'differences' => []];
        try {
            $t0 = microtime(true);
            $old = $this->answer($case['old'], $case['params']);
            $t1 = microtime(true);
            $new = $this->answer($case['new'], $case['params']);
            $result['seconds'] = [$t1 - $t0, microtime(true) - $t1];
        } catch (\Throwable $e) {
            $result['status'] = 'error';
            $result['differences'] = [get_class($e).': '.$e->getMessage().' ('.str_replace(base_path().DIRECTORY_SEPARATOR, '', $e->getFile()).':'.$e->getLine().')'];

            return $result;
        }

        $differences = [];
        $rounding = false;
        $this->compare($old, $new, '$', $differences, $rounding);
        if ($differences === []) {
            $result['status'] = $rounding ? 'rounding' : 'match';
        } else {
            $orderOnly = $this->canonical($old) === $this->canonical($new);
            $result['status'] = $orderOnly ? 'order' : 'different';
            $result['differences'] = $orderOnly ? ['same values, different order (first: '.$differences[0].')'] : $differences;
            if ($this->option('raw')) {
                $result['old'] = $old;
                $result['new'] = $new;
            }
        }

        return $result;
    }

    /** Calls a controller method with a fresh request and returns its answer as plain JSON data */
    private function answer(array|\Closure $target, array $params): mixed
    {
        if ($target instanceof \Closure) {
            return json_decode(json_encode($target($params)), true);
        }

        [$namespace, $class, $method] = $target;
        $class = $namespace ? $namespace.'\\'.$class : $class;
        $request = Request::create('/', 'POST', $params);
        app()->instance('request', $request);

        $answer = app($class)->{$method}($request);
        if ($answer instanceof Response) {
            $answer = $answer->getContent();

            return json_decode($answer, true);
        }

        return json_decode(json_encode($answer), true);
    }

    private function compare(mixed $old, mixed $new, string $path, array &$differences, bool &$rounding): void
    {
        if (count($differences) >= 50) {
            return;
        }
        if (is_array($old) && is_array($new)) {
            foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $key) {
                if (! array_key_exists($key, $new)) {
                    $differences[] = "{$path}.{$key}: only in old";
                } elseif (! array_key_exists($key, $old)) {
                    $differences[] = "{$path}.{$key}: only in new";
                } else {
                    $this->compare($old[$key], $new[$key], "{$path}.{$key}", $differences, $rounding);
                }
            }

            return;
        }
        if (is_numeric($old) && is_numeric($new)) {
            $gap = abs((float) $old - (float) $new);
            if ($gap == 0) {
                return;
            }
            if ($gap <= self::ROUNDING || $gap <= 1e-9 * max(1, abs((float) $old))) {
                $rounding = true;

                return;
            }
        }
        if ($old !== $new && ! (is_numeric($old) && is_numeric($new) && (float) $old == (float) $new)) {
            $differences[] = "{$path}: old ".json_encode($old).', new '.json_encode($new);
        }
    }

    /** The value with every list sorted, to tell order-only differences from real ones */
    private function canonical(mixed $value): string
    {
        $sort = function ($value) use (&$sort) {
            if (! is_array($value)) {
                return is_float($value) ? round($value, 6) : $value;
            }
            $value = array_map($sort, $value);
            if (array_is_list($value)) {
                usort($value, fn ($a, $b) => strcmp(json_encode($a), json_encode($b)));
            } else {
                ksort($value);
            }

            return $value;
        };

        return json_encode($sort($value));
    }
}
