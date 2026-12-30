<?php

namespace Tests\Feature\Backend;

use App\Models\DrafterAiAccount;
use App\Models\DrafterAiDecision;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\FeatureTestCase;

/** The Drafter's in-browser suggestions: the page switch, the decision log and the player lookup. */
class DrafterAiTest extends FeatureTestCase
{
    private const DRAFT_ID = '7b1f6c1e-52a4-4d0b-9f0e-3a1c5f0e9d11';

    private function decision(array $overrides = []): array
    {
        return array_merge([
            'session_id' => '2c0d7f6a-91b3-4e58-8a77-6f1d2b3c4d5e',
            'draft_id' => self::DRAFT_ID,
            'event' => 'choice',
            'step' => 4,
            'acting_team' => 'you',
            'first_pick' => 'you',
            'draft' => [1, 2, null, 4],
            'hero_id' => 31,
            'chosen_via' => 'list',
            'ai_rank' => 2,
            'ai_status' => 'ready',
            'ai_suggestions' => [
                ['hero' => 12, 'win' => 0.5312, 'share' => 0.41],
                ['hero' => 31, 'win' => 0.5270, 'share' => 0.22],
            ],
            'ai_shown' => 2,
            'ai_value' => 0.5103,
            'ai_sims' => 320,
            'ai_ms' => 1450,
            'ai_map' => 'Cursed Hollow',
            'ai_tier' => 'mid',
            'model_version' => '2026-12-19-3521ae8',
            'players_entered' => true,
            'players_yours' => 2,
            'players_enemy' => 0,
            'players_pinned' => 1,
            'players_region' => 1,
        ], $overrides);
    }

    private function log(array $overrides = [])
    {
        return $this->postJson('/api/v1/drafter/log', $this->decision($overrides));
    }

    private function logged(): int
    {
        return DrafterAiDecision::where('draft_id', self::DRAFT_ID)->count();
    }

    private function account(array $overrides = []): void
    {
        DrafterAiAccount::create(array_merge([
            'region' => 1, 'blizz_id' => 990001, 'name' => 'Drafttest', 'discriminator' => 1234, 'mmr' => 2500,
            'last_played' => '2024-02-01', 'games' => 120, 'recent_games' => 30, 'top_heroes' => "\x00\x01\x02", 'card' => "\x03\x03card",
        ], $overrides));
        Cache::forget('drafter_ai_accounts_through');
    }

    private function players(array $names, ?int $region = null)
    {
        return $this->postJson('/api/v1/drafter/players', ['names' => $names, 'region' => $region]);
    }

    // The page

    public function test_the_page_is_the_in_browser_drafter_by_default(): void
    {
        $this->get('/Drafter?game_map=Cursed+Hollow&draft=abathur')->assertOk()
            ->assertSee('<drafter-ai', false)
            ->assertSee(':log-decisions="true"', false)
            ->assertSee('abathur')
            ->assertDontSee('<drafter'."\n", false);
    }

    public function test_switched_off_the_page_is_the_hp_draft_value_drafter(): void
    {
        config(['drafter.ai_enabled' => false]);

        $this->get('/Drafter')->assertOk()
            ->assertSee('<drafter'."\n", false)
            ->assertSee(':gametypedefault=', false)
            ->assertSee(':defaulttimeframe=', false)
            ->assertDontSee('drafter-ai', false)
            ->assertDontSee('log-decisions', false);
    }

    // The decision log

    public function test_a_decision_is_stored_with_the_list_as_shown(): void
    {
        $this->log()->assertNoContent();

        $row = DrafterAiDecision::where('draft_id', self::DRAFT_ID)->sole();
        $this->assertSame('choice', $row->event);
        $this->assertSame([1, 2, null, 4], $row->draft);
        $this->assertSame(31, $row->hero_id);
        $this->assertSame(2, $row->ai_rank);
        $this->assertEquals(['hero' => 31, 'win' => 0.527, 'share' => 0.22], $row->ai_suggestions[1]);
        $this->assertTrue($row->players_entered);
        $this->assertSame(1, $row->players_region);
        $this->assertNotNull($row->fresh()->date_time);
    }

    public function test_an_enemy_step_and_a_finished_draft_are_stored(): void
    {
        $this->log([
            'acting_team' => 'enemy', 'step' => 5, 'chosen_via' => 'board', 'ai_rank' => null,
            'ai_suggestions' => [['hero' => 12, 'likely' => 0.31, 'win' => 0.48], ['hero' => 40, 'likely' => 0.2, 'win' => null]],
        ])->assertNoContent();
        $this->log([
            'event' => 'complete', 'step' => 16, 'acting_team' => null, 'hero_id' => null, 'chosen_via' => null, 'ai_rank' => null,
            'draft' => range(1, 16), 'ai_suggestions' => null, 'ai_shown' => null, 'ai_sims' => null, 'ai_ms' => null,
        ])->assertNoContent();

        $this->assertSame(2, $this->logged());
        $this->assertEquals(['hero' => 40, 'likely' => 0.2, 'win' => null], DrafterAiDecision::where('draft_id', self::DRAFT_ID)->where('event', 'choice')->sole()->ai_suggestions[1]);
    }

    public function test_a_decision_that_does_not_fit_is_refused(): void
    {
        $refused = [
            ['event' => 'clicked'],
            ['session_id' => 'not-a-uuid'],
            ['step' => 17],
            ['first_pick' => 'team1'],
            ['chosen_via' => 'strip'],
            ['draft' => range(1, 17)],
            ['ai_tier' => 'grandmaster'],
            ['ai_suggestions' => [['hero' => 12, 'win' => 1.4]]],
            ['ai_suggestions' => [['hero' => 12, 'win' => 0.5, 'battletag' => 'Someone#1234']]],
            ['ai_suggestions' => array_fill(0, 31, ['hero' => 12, 'win' => 0.5])],
            ['players_yours' => 6],
            ['players_region' => 4],
            ['players_entered' => 'Someone#1234'],
        ];

        foreach ($refused as $overrides) {
            $this->log($overrides)->assertStatus(422)->assertExactJson(['status' => 'failure to validate inputs']);
        }
        $this->assertSame(0, $this->logged());
    }

    public function test_nothing_about_the_visitor_is_stored(): void
    {
        $columns = Schema::connection('heroesprofile_logs')->getColumnListing('drafter_ai_decisions');

        $this->assertSame([], array_values(array_filter($columns, fn ($column) => preg_match('/ip|battletag|blizz|account|user|name|email|agent/i', $column))));

        // Fields the log doesn't know are dropped, not stored
        $this->log(['battletag' => 'Someone#1234', 'names' => ['Someone#1234'], 'ip' => '203.0.113.50'])->assertNoContent();
        $stored = json_encode(DB::connection('heroesprofile_logs')->table('drafter_ai_decisions')->where('draft_id', self::DRAFT_ID)->sole());
        $this->assertStringNotContainsString('Someone', $stored);
        $this->assertStringNotContainsString('203.0.113.50', $stored);
    }

    public function test_logging_can_be_switched_off(): void
    {
        config(['drafter.log_decisions' => false]);
        $this->log()->assertNoContent();

        config(['drafter.log_decisions' => true, 'drafter.ai_enabled' => false]);
        $this->log()->assertNoContent();

        $this->assertSame(0, $this->logged());
    }

    public function test_both_endpoints_are_rate_limited(): void
    {
        $middleware = fn (string $uri) => Route::getRoutes()->match(request()->create($uri, 'POST'))->gatherMiddleware();

        $this->assertContains('throttle:120,1', $middleware('/api/v1/drafter/log'));
        $this->assertContains('throttle:30,1', $middleware('/api/v1/drafter/players'));

        $this->account();
        for ($i = 0; $i < 30; $i++) {
            $this->players(['Drafttest#1234'])->assertOk();
        }
        $this->players(['Drafttest#1234'])->assertTooManyRequests();
    }

    // The player lookup

    public function test_a_full_battletag_is_matched_and_a_bare_name_is_ranked(): void
    {
        $this->account();
        $this->account(['blizz_id' => 990002, 'discriminator' => 5678, 'region' => 2, 'mmr' => 1800]);

        $results = $this->players(['Drafttest#1234', 'drafttest', 'Nobodyhere'])->assertOk()
            ->assertJsonPath('through', '2024-02-01')
            ->assertJsonPath('context.region', 1)
            ->json('results');

        $this->assertSame(['Drafttest#1234', 'drafttest', 'Nobodyhere'], array_column($results, 'query'));
        $this->assertSame('matched', $results[0]['status']);
        $this->assertSame([
            'name' => 'Drafttest', 'discriminator' => 1234, 'region' => 1, 'mmr' => 2500, 'lastPlayed' => '2024-02-01',
            'games' => 120, 'recentGames' => 30, 'topHeroes' => [0, 1, 2], 'card' => base64_encode("\x03\x03card"),
        ], $results[0]['candidates'][0]);
        // The bare name: the account in the region of the player given in full comes first
        $this->assertSame(1234, $results[1]['candidates'][0]['discriminator']);
        $this->assertSame(['query' => 'Nobodyhere', 'status' => 'none', 'candidates' => []], $results[2]);
    }

    public function test_private_and_banned_accounts_are_never_returned(): void
    {
        $this->account();
        DB::table('banned_accounts')->insert(['blizz_id' => 990001, 'region' => 1]);
        Cache::memo()->forget('restricted_account_keys_all_regions');

        $this->players(['Drafttest#1234', 'Drafttest'])->assertOk()
            ->assertJsonPath('results.0.status', 'none')
            ->assertJsonPath('results.1.status', 'none');
    }

    public function test_a_lookup_that_does_not_fit_is_refused(): void
    {
        foreach ([[], array_fill(0, 11, 'Drafttest'), [str_repeat('a', 20)], ['']] as $names) {
            $this->players($names)->assertStatus(422)->assertExactJson(['status' => 'failure to validate inputs']);
        }
        $this->players(['Drafttest'], 4)->assertStatus(422);
        // Not a name a BattleTag can be: answered, never looked up
        $this->players(['a b#c'])->assertOk()->assertJsonPath('results.0.status', 'none');
    }

    public function test_the_lookup_is_gone_when_the_drafter_is_switched_off(): void
    {
        config(['drafter.ai_enabled' => false]);

        $this->players(['Drafttest#1234'])->assertNotFound();
    }
}
