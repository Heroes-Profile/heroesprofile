<?php

namespace App\Console\Commands;

use App\Http\Controllers\BattletagSearchController;
use App\Http\Controllers\Global as GlobalControllers;
use App\Http\Controllers\MatchSearchController;
use App\Http\Controllers\SingleMatchController;
use App\Http\Controllers\V1\Player as V1Player;
use App\Http\Controllers\V2\Player;
use App\Parity\Legacy;
use App\Services\Api\ReplayIndexService;
use App\Services\GlobalDataService;
use App\Support\AnalyticalDb;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends the same requests through the pre-port controllers (App\Parity\Legacy, MySQL) and the current ones
 * (analyticaldb) and compares the answers. Run where both databases are reachable; it only reads.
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
        {--out= : write the full report (JSON) here}';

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
        $cases[] = ['name' => "{$who}: battletag search", 'old' => [Legacy::class, 'BattletagSearchController', 'battletagSearch'],
            'new' => [null, BattletagSearchController::class, 'battletagSearch'], 'params' => ['userinput' => $player['battletag']]];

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
        ];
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
