<?php

namespace Tests\Feature\Backend;

use App\Models\BattlenetAccount;
use App\Models\BattlenetPublishedBoard;
use App\Services\BoardChecker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Characterization\SeedFixtures;
use Tests\Feature\FeatureTestCase;

/** Publishing a board: sent, waiting, sent again and taken down */
class DashboardPublishTest extends FeatureTestCase
{
    use SeedFixtures;

    private const ACCOUNT = 900071;

    private const FORM = ['description' => 'About it', 'tags' => ['hero_guide', 'fun'], 'hero' => 'Abathur', 'keep_players' => false, 'accept_terms' => true];

    protected function tearDown(): void
    {
        RateLimiter::clear('dashboard-publish:'.self::ACCOUNT);
        foreach (['battlenet_published_boards', 'battlenet_dashboard_accounts', 'battlenet_dashboard_cards', 'battlenet_dashboard_boards'] as $table) {
            DB::connection('heroesprofile')->table($table)->where('battlenet_accounts_id', self::ACCOUNT)->delete();
        }
        parent::tearDown();
    }

    private function board(): string
    {
        $this->actingAs((new BattlenetAccount)->forceFill(['battlenet_accounts_id' => self::ACCOUNT, 'battlenet_id' => 1, 'battletag' => 'Test#1', 'blizz_id' => 1, 'region' => 1, 'patreon' => 0, 'private' => 0]));
        $id = $this->postJson('/api/v2/dashboard/boards', ['name' => 'Mine'])->assertOk()->json('board.id');

        return "/api/v2/dashboard/boards/{$id}";
    }

    public function test_a_board_waits_and_is_taken_down(): void
    {
        $url = $this->board();
        $id = (int) basename($url);
        $this->postJson("$url/publish", self::FORM)->assertStatus(422);
        $this->postJson('/api/v2/dashboard/cards', ['board_id' => $id, 'card_type' => 'note', 'content' => ['text' => 'First']])->assertOk();

        foreach ([['description' => ''], ['tags' => []], ['tags' => ['nope']], ['tags' => ['fun', 'meta', 'bans', 'tools']], ['hero' => 'Nobody']] as $wrong) {
            $this->postJson("$url/publish", $wrong + self::FORM)->assertStatus(422);
        }
        $this->postJson("$url/publish", ['accept_terms' => false] + self::FORM)->assertStatus(422)->assertJsonPath('status', 'terms');
        $this->postJson("$url/publish", self::FORM)->assertOk()->assertJsonPath('published.live_at', null)->assertJsonPath('published.tags', self::FORM['tags']);
        $row = BattlenetPublishedBoard::where('board_id', $id)->firstOrFail();
        $this->assertSame('First', $row->waiting['words']);

        // Turned down, then sent again
        $row->forceFill(['rejected_at' => now(), 'rejected_reason' => 'No'])->save();
        $this->patchJson($url, ['name' => 'Renamed'])->assertOk()->assertJsonPath('board.published.rejected_reason', 'No')->assertJsonPath('board.published.waiting_at', null);
        $this->postJson("$url/publish", self::FORM)->assertOk()->assertJsonPath('published.rejected', false);
        $this->assertSame('Renamed', $row->refresh()->waiting['name']);

        $this->deleteJson("$url/publish")->assertOk();
        $this->patchJson($url, ['name' => 'Renamed'])->assertOk()->assertJsonPath('board.published', null);
    }

    public function test_the_check_tells_the_admin_and_stops_nothing(): void
    {
        $checker = new class extends BoardChecker
        {
            public ?array $answer = ['allowed' => false, 'summary' => 'Rude', 'problems' => [['item' => '#1', 'quote' => 'words', 'why' => 'rude']]];

            public string $read = '';

            public function ask(string $text, string $about, array $pictures = []): ?array
            {
                $this->read = $text;

                return $this->answer;
            }
        };
        $this->app->instance(BoardChecker::class, $checker);

        $url = $this->board();
        $this->postJson('/api/v2/dashboard/cards', ['board_id' => (int) basename($url), 'card_type' => 'note', 'content' => ['text' => 'Some words']])->assertOk();
        $this->postJson("$url/publish", self::FORM)->assertOk()->assertJsonMissing(['Rude']);
        $row = BattlenetPublishedBoard::where('board_id', (int) basename($url))->firstOrFail();
        $this->assertStringContainsString('Some words', $checker->read);
        $this->assertEquals($checker->answer, array_diff_key($row->waiting_check, ['picture' => 1]));
        $this->assertTrue(BattlenetPublishedBoard::toReview()->whereKey($row->published_id)->exists());

        // A new version starts unchecked, and an answer about the one before is dropped
        $checker->answer = null;
        $this->travel(1)->minutes();
        $this->postJson("$url/publish", self::FORM)->assertOk();
        $this->assertNull($row->refresh()->waiting_check);
        $old = $row->replicate()->forceFill(['published_id' => $row->published_id, 'waiting_at' => now()->subHour()]);
        $checker->answer = ['allowed' => true, 'summary' => 'Fine', 'problems' => []];
        $checker->checkWaiting($old);
        $this->assertNull($row->refresh()->waiting_check);

        // Check now, in the admin console
        $checker->checkWaiting($row);
        $row->refresh()->approve();
        $this->assertNull($row->refresh()->waiting_check);
    }

    public function test_only_so_many_times_a_day(): void
    {
        $url = $this->board();
        $this->postJson('/api/v2/dashboard/cards', ['board_id' => (int) basename($url), 'card_type' => 'note'])->assertOk();
        for ($i = 0; $i < config('dashboard.publish.per_day'); $i++) {
            $this->postJson("$url/publish", self::FORM)->assertOk();
        }
        $this->postJson("$url/publish", self::FORM)->assertStatus(429);
    }

    public function test_only_the_owner(): void
    {
        $this->board();
        $this->postJson('/api/v2/dashboard/boards/999999999/publish', self::FORM)->assertNotFound();
        $this->deleteJson('/api/v2/dashboard/boards/999999999/publish')->assertNotFound();
    }
}
