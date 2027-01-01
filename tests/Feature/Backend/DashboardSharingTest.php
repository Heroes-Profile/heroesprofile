<?php

namespace Tests\Feature\Backend;

use App\Models\BattlenetAccount;
use App\Models\BattlenetDashboardAccount;
use App\Models\BattlenetDashboardBoard;
use App\Services\BoardChecker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Characterization\SeedFixtures;
use Tests\Feature\FeatureTestCase;

/** Sharing a board by link: the terms, the automatic check (Claude faked), reports and bans */
class DashboardSharingTest extends FeatureTestCase
{
    use SeedFixtures;

    private const ACCOUNT = 900073;

    // What the check answers, and how often it was asked
    private ?array $answer = ['allowed' => true, 'summary' => 'Fine', 'problems' => []];

    private int $asked = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->bind(BoardChecker::class, fn () => new class(function () {
            $this->asked++;

            return $this->answer;
        }) extends BoardChecker
        {

            public function __construct(private \Closure $reply) {}

            public function ask(string $text, string $about, array $pictures = []): ?array
            {
                return ($this->reply)();
            }
        });
    }

    protected function tearDown(): void
    {
        RateLimiter::clear('board-check:'.self::ACCOUNT);
        $accounts = range(self::ACCOUNT, self::ACCOUNT + 3);
        foreach (['battlenet_dashboard_reports', 'battlenet_dashboard_accounts', 'battlenet_dashboard_cards', 'battlenet_dashboard_boards'] as $table) {
            DB::connection('heroesprofile')->table($table)->whereIn('battlenet_accounts_id', $accounts)->delete();
        }
        parent::tearDown();
    }

    private function logIn(int $account = self::ACCOUNT): void
    {
        $this->actingAs((new BattlenetAccount)->forceFill(['battlenet_accounts_id' => $account, 'battlenet_id' => 1, 'battletag' => 'Test#1', 'blizz_id' => 1, 'region' => 1, 'patreon' => 0, 'private' => 0]));
    }

    private function board(): string
    {
        $this->logIn();
        $id = $this->postJson('/api/v2/dashboard/boards', ['name' => 'Mine'])->assertOk()->json('board.id');

        return "/api/v2/dashboard/boards/{$id}";
    }

    private function share(string $url): array
    {
        return $this->postJson("$url/share", ['enabled' => true, 'accept_terms' => true])->assertOk()->json('board');
    }

    public function test_sharing_needs_the_terms_once(): void
    {
        $url = $this->board();
        $this->postJson("$url/share", ['enabled' => true])->assertStatus(422)->assertJsonPath('status', 'terms');
        $this->assertSame('clean', $this->share($url)['share_state']);
        $this->postJson("$url/share", ['enabled' => true])->assertOk();

        config(['dashboard.terms_version' => 2]);
        $this->postJson("$url/share", ['enabled' => true])->assertStatus(422);
        $this->get('/Dashboard/Terms')->assertOk();
    }

    public function test_a_flagged_board_is_off_until_it_changes_and_passes(): void
    {
        $url = $this->board();
        $this->answer = ['allowed' => false, 'summary' => 'Bad', 'problems' => [['item' => '#1', 'quote' => 'words', 'why' => 'rude']]];
        $board = $this->share($url);
        $this->assertSame(['flagged', ['words']], [$board['share_state'], $board['share_found']]);
        $this->get('/Dashboard/Shared/'.$board['share_token'])->assertNotFound();

        // Unchanged, it isn't read again, whatever the answer would be
        $this->answer = ['allowed' => true, 'summary' => 'Fine', 'problems' => []];
        $this->assertSame('flagged', $this->share($url)['share_state']);
        $this->assertSame(1, $this->asked);

        $this->patchJson($url, ['name' => 'Better'])->assertOk();
        $this->assertSame('clean', $this->share($url)['share_state']);
        $this->get('/Dashboard/Shared/'.$board['share_token'])->assertOk();
    }

    public function test_a_later_change_is_checked(): void
    {
        $url = $this->board();
        $this->share($url);
        $this->patchJson($url, ['name' => 'Worse'])->assertOk();
        $this->answer = ['allowed' => false, 'summary' => 'Bad', 'problems' => []];
        $board = BattlenetDashboardBoard::findOrFail((int) basename($url));

        // Looked at a moment ago
        app(BoardChecker::class)->recheck($board);
        $this->assertSame('clean', $board->refresh()->share_state);

        $board->forceFill(['share_checked_at' => now()->subHour()])->save();
        app(BoardChecker::class)->recheck($board);
        $this->assertSame('flagged', $board->refresh()->share_state);
    }

    public function test_without_an_answer_the_link_works(): void
    {
        $this->answer = null;
        $board = $this->share($this->board());
        $this->assertNull($board['share_state']);
        $this->get('/Dashboard/Shared/'.$board['share_token'])->assertOk();
    }

    public function test_three_reports_turn_the_link_off(): void
    {
        $token = $this->share($this->board())['share_token'];
        foreach ([1, 1, 2] as $reporter) {
            $this->logIn(self::ACCOUNT + $reporter);
            $this->postJson("/api/v2/dashboard/shared/$token/report", ['reason' => 'Rude'])->assertOk();
        }
        $this->get("/Dashboard/Shared/$token")->assertOk();
        $this->logIn(self::ACCOUNT + 3);
        $this->postJson("/api/v2/dashboard/shared/$token/report", ['reason' => 'Rude'])->assertOk();
        $this->get("/Dashboard/Shared/$token")->assertNotFound();
    }

    public function test_a_banned_account_has_no_dashboard(): void
    {
        $url = $this->board();
        $token = $this->share($url)['share_token'];
        $ban = BattlenetDashboardAccount::forAccount(self::ACCOUNT);
        $ban->forceFill(['banned_at' => now(), 'ban_reason' => 'Harassment'])->save();

        $this->get('/Dashboard')->assertForbidden()->assertSee('Harassment');
        $this->patchJson($url, ['name' => 'No'])->assertForbidden()->assertJsonPath('status', 'banned');
        $this->get("/Dashboard/Shared/$token")->assertNotFound();

        $ban->forceFill(['banned_at' => null])->save();
        $this->get("/Dashboard/Shared/$token")->assertOk();
    }
}
