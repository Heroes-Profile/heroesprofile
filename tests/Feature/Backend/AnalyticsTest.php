<?php

namespace Tests\Feature\Backend;

use App\Models\Api\ApiAccount;
use App\Models\BattlenetAccount;
use App\Services\AnalyticsQueryService;
use App\Services\AnalyticsService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Characterization\AssertsSnapshots;
use Tests\Feature\FeatureTestCase;
use Tests\Support\CopiesGamesToAnalyticalDb;
use Tests\Support\FakeAnalyticsQueries;

/**
 * Player Analytics with the analytics source simulated: who gets in, which games it covers (the ones with rows in
 * hp_deep, the newest free_games without a subscription), and every data tab's queries and post-processing.
 */
class AnalyticsTest extends FeatureTestCase
{
    use AssertsSnapshots;
    use CopiesGamesToAnalyticalDb;

    private const BLIZZ_ID = 900010;

    private const REGION = 1;

    /** Season games (after analytics.cutover): with analytics at the latest version, at an older one, and two without */
    private const CURRENT = 99000001;

    private const OUTDATED = 99000002;

    private const ARCHIVED = 99000003;

    private const UPLOADED = 99000004;

    private FakeAnalyticsQueries $bigQuery;

    protected function setUp(): void
    {
        parent::setUp();

        // Analytics only counts games after the 2026-10-02 cutover
        Carbon::setTestNow(Carbon::parse('2026-11-10 12:00:00', 'UTC'));

        config(['analytics.allowlist' => [67280]]);

        $this->bigQuery = new FakeAnalyticsQueries;
        $this->app->instance(AnalyticsQueryService::class, $this->bigQuery);

        $this->seedSeasonGames();
    }

    private function seedSeasonGames(): void
    {
        $db = DB::connection('heroesprofile');

        foreach ([self::CURRENT, self::OUTDATED, self::ARCHIVED, self::UPLOADED] as $i => $replayId) {
            $db->table('replay')->insert([
                'replayID' => $replayId, 'game_type' => 5, 'game_date' => Carbon::parse('2026-10-10 18:00:00')->addHours($i),
                'game_length' => 1200, 'game_map' => 1, 'game_version' => '2.55.12.94786', 'region' => self::REGION,
                'date_added' => '2026-10-11 00:00:00',
            ]);
            $db->table('player')->insert([
                'replayID' => $replayId, 'blizz_id' => self::BLIZZ_ID, 'battletag' => 1, 'hero' => 80,
                'hero_level' => 20, 'team' => 0, 'winner' => $i % 2,
            ]);
        }

        $this->copyGamesToAnalyticalDb([self::CURRENT, self::OUTDATED, self::ARCHIVED, self::UPLOADED]);
        $this->giveGamesAnalytics([self::CURRENT], config('analytics.latest_extract_v'));
        $this->giveGamesAnalytics([self::OUTDATED], config('analytics.extract_v'));
    }

    private function user(array $attributes = []): BattlenetAccount
    {
        $user = BattlenetAccount::forceCreate($attributes + [
            'battlenet_accounts_id' => 900010, 'battlenet_id' => 900010, 'battletag' => 'Tester#1234',
            'blizz_id' => self::BLIZZ_ID, 'region' => self::REGION,
        ]);
        $this->actingAs($user);

        return $user;
    }

    private function onTrial(): BattlenetAccount
    {
        $user = $this->user();
        $this->postJson('/Analytics/Trial')->assertOk()->assertJson(['started' => true]);

        return $user->refresh();
    }

    public function test_without_access_the_data_is_hidden_until_a_trial_starts(): void
    {
        $user = $this->user();
        $access = app(AnalyticsService::class)->access($user);
        $this->assertFalse($access['allowed']);
        $this->assertTrue($access['trial_available']);

        $this->postJson('/Analytics/Data/deaths')->assertNotFound();

        $this->postJson('/Analytics/Trial')->assertOk()->assertJson(['started' => true]);
        $this->postJson('/Analytics/Trial')->assertOk()->assertJson(['started' => false]);

        $access = app(AnalyticsService::class)->access($user->refresh());
        $this->assertSame('trial', $access['via']);
        $this->assertSame('2026-11-17 12:00:00', $access['trial_ends_at']->format('Y-m-d H:i:s'));
        $this->postJson('/Analytics/Data/deaths')->assertOk();

        // A week later the trial is over and can't be restarted this stage
        $this->travel(8)->days();
        $access = app(AnalyticsService::class)->access($user->refresh());
        $this->assertFalse($access['allowed']);
        $this->assertFalse($access['trial_available']);
        $this->postJson('/Analytics/Data/deaths')->assertNotFound();
    }

    public function test_access_through_the_allowlist_patreon_or_a_paid_api_plan(): void
    {
        $user = $this->user();
        $analytics = app(AnalyticsService::class);

        config(['analytics.allowlist' => [self::BLIZZ_ID]]);
        $this->assertSame('allowlist', $analytics->access($user)['via']);
        $this->assertNull($analytics->gameLimit($user), 'no newest-games cap for the allowlist');
        config(['analytics.allowlist' => [67280]]);

        DB::connection('heroesprofile')->table('patreon_accounts')->insert([
            'battlenet_accounts_id' => $user->battlenet_accounts_id, 'site_flair' => 1, 'ad_free' => 0,
        ]);
        $this->assertSame('patreon', $analytics->access($user->refresh())['via']);
        DB::connection('heroesprofile')->table('patreon_accounts')->where('battlenet_accounts_id', $user->battlenet_accounts_id)->delete();

        // The seeded "basic" API account has a paid plan
        ApiAccount::where('email', 'basic@heroesprofile.test')->update(['analytics_blizz_id' => self::BLIZZ_ID, 'analytics_region' => self::REGION]);
        $this->assertSame('api', $analytics->access($user->refresh())['via']);
    }

    public function test_status_counts_the_season_games_with_analytics(): void
    {
        $analytics = app(AnalyticsService::class);

        $this->assertSame(['total' => 4, 'done' => 2, 'limit' => null], $analytics->status(self::BLIZZ_ID, self::REGION));
        $this->assertSame(['total' => 4, 'done' => 1, 'limit' => 1], $analytics->status(self::BLIZZ_ID, self::REGION, 1));

        $this->assertSame(0, $analytics->fromReplay(self::BLIZZ_ID, self::REGION, null), 'no cap');
        $this->assertSame(0, $analytics->fromReplay(self::BLIZZ_ID, self::REGION, 100), 'fewer games than the cap');
        $this->assertSame(self::OUTDATED, $analytics->fromReplay(self::BLIZZ_ID, self::REGION, 1), 'the newest game with analytics');
    }

    public function test_without_a_subscription_analytics_covers_the_newest_games(): void
    {
        $this->onTrial();
        config(['analytics.free_games' => 1]);

        $this->postJson('/Analytics/Data/stacks')->assertOk();
        $this->assertSame(self::OUTDATED, end($this->bigQuery->calls)['params']['from_replay']);

        $games = $this->postJson('/Analytics/Data/games')->assertOk()->json('games');
        $this->assertSame([false, false, true, false], array_column($games, 'processed'), 'the older game with analytics is past the cap');

        $this->postJson('/Analytics/Data/stacks', ['game' => self::CURRENT])->assertNotFound();
        $this->postJson('/Analytics/Data/stacks', ['game' => self::OUTDATED])->assertOk();
    }

    public static function tabs(): array
    {
        return collect(AnalyticsQueryService::TABS)->mapWithKeys(fn ($tab) => [$tab => [$tab]])->all();
    }

    #[DataProvider('tabs')]
    public function test_each_tab_queries_with_the_filters(string $tab): void
    {
        $this->onTrial();
        // Real rows: the app's own queries for the sample player, run against BigQuery on 2026-11-18 (up to 50 per query;
        // ClickHouse answers with the same columns). Post-processing runs on them as it does in production.
        $this->bigQuery->rows = json_decode(file_get_contents(__DIR__."/../../Fixtures/analytics-bigquery/{$tab}.json"), true);

        $response = $this->postJson("/Analytics/Data/{$tab}", ['game_type' => ['sl'], 'game_map' => ['Battlefield of Eternity'], 'hero' => 80]);
        $response->assertOk();

        $this->assertMatchesSnapshot("analytics tab {$tab}", [
            'response' => $response->json(),
            'queries' => array_map(fn ($call) => [
                'queries' => array_map('sha1', $call['queries']),
                'params' => $call['params'],
            ], $this->bigQuery->calls),
        ]);

        // A second look comes from cache
        $calls = count($this->bigQuery->calls);
        $this->postJson("/Analytics/Data/{$tab}", ['game_type' => ['sl'], 'game_map' => ['Battlefield of Eternity'], 'hero' => 80])->assertOk();
        $this->assertCount($calls, $this->bigQuery->calls);
    }

    public function test_tab_results_are_recomputed_once_more_games_load(): void
    {
        $this->onTrial();
        $this->postJson('/Analytics/Data/stacks')->assertOk();
        $before = count($this->bigQuery->calls);

        $this->giveGamesAnalytics([self::ARCHIVED], config('analytics.latest_extract_v'));

        $this->postJson('/Analytics/Data/stacks')->assertOk();
        $this->assertGreaterThan($before, count($this->bigQuery->calls));
    }

    public function test_deaths_names_the_players_behind_the_numbers(): void
    {
        $this->onTrial();
        $this->bigQuery->rows = ['nemesis_players' => [['blizz_id' => 67280, 'deaths' => 3], ['blizz_id' => 1, 'deaths' => 1]]];

        $response = $this->postJson('/Analytics/Data/deaths')->assertOk();

        $this->assertSame('Zemill', $response->json('nemesis_players.0.battletag'));
        $this->assertNull($response->json('nemesis_players.1.battletag'), 'an unknown player stays unnamed');
        $this->assertArrayHasKey('layout', $response->json());
    }

    public function test_activity_names_abilities_from_their_build_links(): void
    {
        $this->onTrial();
        DB::connection('heroesprofile')->table('ability_links')->insert([
            ['build' => 90000, 'abil_link' => 17, 'ability_id' => 'DeckardHealingPotion', 'hero_id' => 80, 'slot' => 'Q', 'name' => 'Healing Potion', 'icon' => 'potion.png', 'confidence' => 'high'],
            ['build' => 90000, 'abil_link' => 18, 'ability_id' => 'Hearthstone', 'hero_id' => null, 'slot' => 'B', 'name' => 'Hearthstone', 'icon' => 'hearth.png', 'confidence' => 'high'],
        ]);
        $this->bigQuery->rows = [
            'hero_games' => [['who' => 'you', 'hero_id' => 80, 'games' => 4]],
            'ability_usage' => [
                ['who' => 'you', 'hero_id' => 80, 'build' => 90000, 'abil_link' => 17, 'games_used' => 3, 'uses' => 30, 'casts' => 28, 'casts_games' => 3, 'avg_first_use' => 40.0],
                ['who' => 'you', 'hero_id' => 80, 'build' => 90000, 'abil_link' => 999, 'games_used' => 1, 'uses' => 1, 'casts' => 1, 'casts_games' => 1, 'avg_first_use' => 5.0],
                // A build with no mapping of its own shows nothing: links move between patches
                ['who' => 'you', 'hero_id' => 80, 'build' => 94786, 'abil_link' => 17, 'games_used' => 2, 'uses' => 20, 'casts' => 19, 'casts_games' => 2, 'avg_first_use' => 30.0],
            ],
        ];

        $usage = $this->postJson('/Analytics/Data/activity')->assertOk()->json('ability_usage');

        $this->assertSame([[
            'who' => 'you', 'hero_id' => 80, 'ability_id' => 'DeckardHealingPotion', 'name' => 'Healing Potion', 'hdp_link_id' => null, 'slot' => 'Q',
            'icon' => 'potion.png', 'confidence' => 'high', 'generic' => false, 'games' => 4, 'games_used' => 3, 'uses' => 30,
            'casts' => 28, 'casts_games' => 3, 'avg_first_use' => 40,
        ]], $usage, 'unmapped links and unmapped builds are dropped');
    }

    public function test_bad_filters_and_unknown_tabs_are_refused(): void
    {
        $this->onTrial();

        $this->postJson('/Analytics/Data/deaths', ['game_type' => ['zz']])->assertUnprocessable();
        $this->postJson('/Analytics/Data/deaths', ['hero' => 99999])->assertUnprocessable();
        $this->postJson('/Analytics/Data/nope')->assertNotFound();
        $this->postJson('/Analytics/Data/deaths', ['game' => 12345])->assertNotFound();
        $this->assertSame([], $this->bigQuery->calls);
    }

    public function test_one_game_view_pins_every_filter_to_that_game(): void
    {
        $this->onTrial();

        $response = $this->postJson('/Analytics/Data/stacks', ['game' => self::CURRENT, 'game_type' => ['ar']])->assertOk();

        $this->assertSame(self::CURRENT, $response->json('game.replay_id'));
        $params = end($this->bigQuery->calls)['params'];
        $this->assertSame([5], $params['game_types'], 'the game\'s own mode, not the filter');
        $this->assertSame(self::CURRENT, $params['replay']);
    }

    public function test_games_list_and_ability_timeline(): void
    {
        $this->onTrial();

        $games = $this->postJson('/Analytics/Data/games')->assertOk()->json('games');
        $this->assertSame([self::UPLOADED, self::ARCHIVED, self::OUTDATED, self::CURRENT], array_column($games, 'replayID'));
        $this->assertSame([false, false, true, true], array_column($games, 'processed'), 'every season game, with analytics or not');

        $this->postJson('/Analytics/Data/ability', ['ability_hero' => 80, 'ability_id' => 'DeckardHealingPotion'])->assertOk()->assertJsonStructure(['timeline']);
        $this->postJson('/Analytics/Data/ability', ['ability_hero' => 80, 'ability_id' => 'bad id;'])->assertUnprocessable();
    }

    public function test_replay_viewer_status(): void
    {
        Storage::fake('gcs-analytics');
        $this->onTrial();

        $this->getJson('/Analytics/Match/Single/'.self::CURRENT.'/Status')->assertOk()->assertExactJson(['ready' => true, 'current' => true]);
        $this->getJson('/Analytics/Match/Single/'.self::OUTDATED.'/Status')->assertOk()
            ->assertExactJson(['ready' => true, 'current' => config('analytics.extract_v') >= config('analytics.latest_extract_v')]);
        $this->getJson('/Analytics/Match/Single/'.self::ARCHIVED.'/Status')->assertOk()->assertExactJson(['ready' => false, 'current' => false]);
        $this->getJson('/Analytics/Match/Single/999/Status')->assertNotFound();
        // Ready, but its document isn't in the bucket
        $this->getJson('/Analytics/Match/Single/'.self::CURRENT.'/Data')->assertNotFound();
    }
}
