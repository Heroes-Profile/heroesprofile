<?php

namespace Tests\Feature\Backend;

use App\Http\Controllers\DashboardController;
use App\Models\BattlenetAccount;
use App\Services\PlayerMmrService;
use App\Support\AnalyticalDb;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Characterization\SeedFixtures;
use Tests\Feature\FeatureTestCase;

/** Cards with rules of their own: Starting League, Analytics, Make Your Own Builds, Talent Paths, and MMR in a recipe */
class DashboardCardsTest extends FeatureTestCase
{
    use SeedFixtures;

    private const ACCOUNT = 900071;

    protected function tearDown(): void
    {
        foreach (['battlenet_dashboard_cards', 'battlenet_dashboard_boards'] as $table) {
            DB::connection('heroesprofile')->table($table)->where('battlenet_accounts_id', self::ACCOUNT)->delete();
        }
        parent::tearDown();
    }

    private function logIn(): void
    {
        $this->actingAs((new BattlenetAccount)->forceFill(['battlenet_accounts_id' => self::ACCOUNT, 'battlenet_id' => 1, 'battletag' => 'Test#1', 'blizz_id' => 1, 'region' => 1, 'patreon' => 0, 'private' => 0]));
    }

    // Starting League

    private function oldLeague(): TestResponse
    {
        return $this->postJson('/api/v2/dashboard/old-league', ['blizz_id' => self::PLAYER_BLIZZ_ID, 'region' => self::PLAYER_REGION]);
    }

    public static function oldLeagues(): array
    {
        return [
            'more Hero League' => [['hl' => [60, 40], 'tl' => [5, 5]], 'hl', ['hl' => 100, 'tl' => 10]],
            'more Team League' => [['hl' => [1, 0], 'tl' => [5, 5]], 'tl', ['hl' => 1, 'tl' => 10]],
            'as many of both' => [['hl' => [5, 5], 'tl' => [4, 6]], 'hl', ['hl' => 10, 'tl' => 10]],
            'only Team League' => [['tl' => [5, 5]], 'tl', ['tl' => 10]],
            'neither' => [[], null, []],
        ];
    }

    #[DataProvider('oldLeagues')]
    public function test_storm_league_starts_from_the_league_with_more_games(array $record, ?string $league, array $games): void
    {
        $this->mock(PlayerMmrService::class)->shouldReceive('overall')
            ->andReturnUsing(fn ($blizzId, $region, $type) => isset($record[$type]) ? (object) ['win' => $record[$type][0], 'loss' => $record[$type][1]] : null);

        $answer = $this->oldLeague()->assertOk()->assertJsonPath('game_type', $league)->json('games');
        $this->assertSame($games, $answer);
    }

    public function test_a_private_players_starting_league_is_refused(): void
    {
        (new BattlenetAccount)->forceFill(['battlenet_accounts_id' => 990002, 'battlenet_id' => 990002, 'battletag' => 'Hidden#1', 'blizz_id' => self::PLAYER_BLIZZ_ID, 'region' => self::PLAYER_REGION, 'private' => 1, 'battlenet_access_token' => 'x', 'remember_token' => 'x'])->save();
        Cache::memo()->forget('restricted_account_keys_all_regions');
        $answer = $this->oldLeague();
        Cache::memo()->forget('restricted_account_keys_all_regions');
        $answer->assertForbidden();
    }

    // Analytics

    public function test_every_analytics_card_is_refused_without_access(): void
    {
        $tabs = collect(config('dashboard.cards'))->whereIn('kind', ['analytics', 'analytics_stat'])->pluck('tab')->unique();
        $this->assertNotEmpty($tabs);
        foreach ($tabs as $tab) {
            // To the login page
            $this->postJson("/Analytics/Data/$tab")->assertRedirect();
        }
        config(['analytics.allowlist' => []]);
        $this->logIn();
        foreach ($tabs as $tab) {
            $this->postJson("/Analytics/Data/$tab")->assertNotFound();
        }
    }

    // A recipe's Heroes Profile MMR

    private function recipe(array $steps, array $filters, array $more = []): TestResponse
    {
        $this->logIn();

        return $this->postJson('/api/v2/dashboard/recipe', $more + ['filters' => $filters, 'steps' => $steps, 'min_games' => 1]);
    }

    private function ratings(): array
    {
        return AnalyticalDb::rows('SELECT toString(toDate(game_date)) AS day, toString(mmr_date_parsed) AS parsed, replay_id, round(1800 + 40 * player_conservative_rating) AS mmr FROM hp.games
            WHERE blizz_id = '.self::PLAYER_BLIZZ_ID.' AND region = '.self::PLAYER_REGION.' AND game_type = 5 AND is_duplicate = 0 AND ifNull(mmr_status, 0) != -1 AND isNotNull(player_conservative_rating)
            ORDER BY game_date, replay_id')->map(fn ($row) => $row->toArray())->all();
    }

    public function test_mmr_by_day_is_after_the_days_last_game(): void
    {
        $last = array_column($this->ratings(), 'mmr', 'day');
        $this->assertNotEmpty($last);
        $rows = $this->recipe([['do' => 'group', 'by' => ['day']], ['do' => 'work_out', 'columns' => ['mmr']]], ['player' => $this->player(), 'game_type' => ['sl']])->assertOk()->json('rows');

        $shown = collect($rows)->filter(fn ($row) => $row['values']['mmr'] !== null)->mapWithKeys(fn ($row) => [substr($row['keys']['day'], 0, 10) => (float) $row['values']['mmr']])->sortKeys();
        $this->assertSame(array_map('floatval', $last), $shown->all());
    }

    public function test_mmr_by_game_is_in_the_order_it_was_worked_out(): void
    {
        $games = collect($this->ratings())->whereNotNull('parsed')->sortBy('parsed')->pluck('mmr')->map(fn ($mmr) => (float) $mmr)->values()->all();
        $this->assertGreaterThan(1, count($games));
        $rows = $this->recipe([['do' => 'group', 'by' => ['game']], ['do' => 'work_out', 'columns' => ['mmr']]], ['player' => $this->player(), 'game_type' => ['sl']])->assertOk()->json('rows');

        $sorted = collect($rows)->sortBy(fn ($row) => $row['keys']['game'])->map(fn ($row) => (float) $row['values']['mmr'])->values()->all();
        $this->assertSame($games, $sorted);
    }

    /** Only one player's own history may go past the usual number of rows */
    public function test_only_a_players_history_gets_more_rows(): void
    {
        config(['recipes.max_rows' => 3, 'recipes.max_player_rows' => 5]);
        $count = fn (array $by, array $filters, array $more = []) => count($this->recipe([['do' => 'group', 'by' => $by], ['do' => 'work_out', 'columns' => ['win_rate']]], $filters, $more)->assertOk()->json('rows'));
        $mine = ['player' => $this->player()];

        $this->assertSame(5, $count(['game'], $mine));
        $this->assertSame(5, $count(['hero', 'season'], $mine));
        $this->assertSame(3, $count(['hero'], $mine));
        $this->assertSame(3, $count(['hero', 'map'], $mine));
        $this->assertSame(3, $count(['hero'], ['timeframe_type' => 'minor', 'timeframe' => [self::NEWEST_GAME_VERSION], 'game_type' => ['sl']], ['min_games' => 10]));
    }

    public function test_mmr_is_one_players_and_has_no_comparison(): void
    {
        $steps = [['do' => 'group', 'by' => ['hero']], ['do' => 'work_out', 'columns' => ['mmr', 'win_rate']]];
        $row = $this->recipe($steps, ['player' => $this->player()], ['compare' => ['who' => 'everyone', 'filters' => []]])->assertOk()->json('rows.0.values');
        $this->assertArrayHasKey('other_win_rate', $row);
        $this->assertArrayNotHasKey('other_mmr', $row);

        $everyone = ['timeframe_type' => 'minor', 'timeframe' => [self::NEWEST_GAME_VERSION], 'game_type' => ['sl']];
        $this->recipe($steps, $everyone)->assertStatus(422);
        $this->recipe([['do' => 'group', 'by' => ['game']], ['do' => 'work_out', 'columns' => ['win_rate']]], $everyone)->assertStatus(422);
    }

    private function player(): array
    {
        return ['battletag' => self::PLAYER_BATTLETAG, 'blizz_id' => self::PLAYER_BLIZZ_ID, 'region' => self::PLAYER_REGION];
    }

    // Settings kept on a card

    private function save(string $type, array $filters): TestResponse
    {
        $this->logIn();
        $id = DB::connection('heroesprofile')->table('battlenet_dashboard_boards')->where('battlenet_accounts_id', self::ACCOUNT)->value('board_id')
            ?? $this->postJson('/api/v2/dashboard/boards', ['name' => 'Mine'])->assertOk()->json('board.id');

        return $this->postJson('/api/v2/dashboard/cards', ['card_type' => $type, 'board_id' => $id, 'filters' => $filters + config("dashboard.cards.$type.default_filters")]);
    }

    public function test_a_build_score_is_kept_and_a_wrong_one_refused(): void
    {
        $recipe = config('dashboard.cards.recipe_own_builds.default_filters.recipe');
        $score = ['weights' => ['win_rate' => 10, 'games' => 0, 'master' => 100], 'trust' => 80, 'levels' => [1, 20], 'min_games' => 50];
        $this->save('recipe_own_builds', ['hero' => self::HERO, 'recipe' => ['score' => $score] + $recipe])->assertOk()->assertJsonPath('card.filters.recipe.score', $score);

        foreach ([
            ['trust' => 101], ['trust' => '50'], ['levels' => [2]], ['levels' => 'all'], ['min_games' => 1], ['weights' => ['win_rate' => 10]],
            ['weights' => ['win_rate' => -1, 'games' => 0, 'master' => 0]], ['extra' => 1],
        ] as $wrong) {
            $this->save('recipe_own_builds', ['hero' => self::HERO, 'recipe' => ['score' => $wrong + $score] + $recipe])->assertStatus(422);
        }
    }

    public function test_talent_paths_keep_their_picks_and_settings(): void
    {
        $picks = ['hero' => self::HERO, 'talents' => ['1' => 100, '7' => 200]];
        $paths = ['show' => 'difference', 'min_games' => 25];
        $this->save('global_talent_builder_paths', ['picks' => $picks, 'paths' => $paths])->assertOk()
            ->assertJsonPath('card.filters.paths', $paths)->assertJsonPath('card.filters.picks.hero', self::HERO);

        foreach ([['show' => 'mine'], ['min_games' => 0], ['min_games' => '5'], ['other' => 1]] as $wrong) {
            $this->save('global_talent_builder_paths', ['paths' => $wrong])->assertStatus(422);
        }
        // They're Talent Paths' alone
        $this->save('global_talent_builder_selected', ['paths' => $paths])->assertStatus(422);
    }

    public function test_build_lab_opens_on_the_whole_latest_major_patch(): void
    {
        $blueprint = (new \ReflectionMethod(DashboardController::class, 'blueprint'))->invoke(app(DashboardController::class), 'build_lab');
        $picker = collect($blueprint['cards'])->firstWhere('type', 'block_timeframe')['content'];
        $this->assertSame(['timeframe' => ['2.57'], 'timeframe_type' => 'major'], $picker);
        $this->assertStringNotContainsString('@major', json_encode($blueprint));
    }
}
