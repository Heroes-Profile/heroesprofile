<?php

namespace Tests\Feature\Backend;

use App\Http\Controllers\DashboardController;
use App\Models\BattlenetAccount;
use App\Models\BattlenetDashboardBoard;
use App\Models\BattlenetDashboardCard;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Characterization\SeedFixtures;
use Tests\Feature\FeatureTestCase;

/** A board's instructions: the example boards' own, and a user's */
class DashboardInstructionsTest extends FeatureTestCase
{
    use SeedFixtures;

    private const ACCOUNT = 900070;

    protected function tearDown(): void
    {
        foreach (['battlenet_dashboard_arrows', 'battlenet_dashboard_cards', 'battlenet_dashboard_boards'] as $table) {
            DB::connection('heroesprofile')->table($table)->where('battlenet_accounts_id', self::ACCOUNT)->delete();
        }
        parent::tearDown();
    }

    public static function boards(): array
    {
        $boards = array_diff_key(require __DIR__.'/../../../config/site_dashboard.php', ['manual' => 1, 'workflow' => 1]);

        return array_combine(array_keys($boards), array_map(fn ($board) => [$board], array_keys($boards)));
    }

    private function logIn(): void
    {
        $this->actingAs((new BattlenetAccount)->forceFill(['battlenet_accounts_id' => self::ACCOUNT, 'battlenet_id' => 1, 'battletag' => 'Test#1', 'blizz_id' => 1, 'region' => 1, 'patreon' => 0, 'private' => 0]));
    }

    #[DataProvider('boards')]
    public function test_every_step_of_an_example_is_about_cards_on_it_and_a_copy_keeps_them(string $board): void
    {
        $this->logIn();
        $view = $this->get("/Dashboard/Examples?board={$board}")->assertOk()->original->getData();
        $types = array_column($view['cards'], 'card_type', 'id');
        $panels = $view['board']['instructions'];
        $steps = array_merge(...array_column($panels, 'steps'));

        $this->assertNotEmpty($steps);
        foreach ($panels as $panel) {
            $this->assertNotEmpty($panel['cards'], 'A panel is beside nothing');
        }
        foreach ($steps as $step) {
            $this->assertNotEmpty($step['cards'], "'{$step['text']}' is about nothing on the board");
            $this->assertSame([], array_diff($step['cards'], array_keys($types)), $step['text']);
        }

        $id = $this->postJson("/api/v2/dashboard/site/{$board}/copy")->assertOk()->json('board.id');
        $copied = BattlenetDashboardBoard::find($id)->instructions;
        $kept = BattlenetDashboardCard::where('board_id', $id)->pluck('card_type', 'dashboard_card_id')->all();
        $about = fn ($panels, $types) => array_map(fn ($panel) => [
            array_map(fn ($card) => $types[$card], $panel['cards']),
            array_map(fn ($step) => [$step['text'], array_map(fn ($card) => $types[$card], $step['cards'])], $panel['steps']),
        ], $panels);
        $this->assertSame($about($panels, $types), $about($copied, $kept));
    }

    public function test_a_user_writes_their_own(): void
    {
        $this->logIn();
        $id = $this->postJson('/api/v2/dashboard/boards', ['name' => 'Mine'])->assertOk()->json('board.id');
        $url = "/api/v2/dashboard/boards/{$id}";
        $steps = [['text' => 'Pick a hero', 'cards' => [5, 6]], ['text' => '', 'cards' => []]];
        // The second was moved, from its cards' corner
        $panels = [['cards' => [4], 'steps' => $steps], ['x' => -280, 'y' => 40, 'cards' => [], 'steps' => []]];

        $this->patchJson($url, ['instructions' => $panels])->assertOk()->assertJsonPath('board.instructions', $panels);
        // Another change to the board leaves them
        $this->patchJson($url, ['name' => 'Renamed'])->assertOk()->assertJsonPath('board.instructions', $panels);
        foreach ([
            [['cards' => [4]]],
            [['cards' => [], 'x' => 'left', 'y' => 0, 'steps' => []]],
            [['cards' => [], 'steps' => [['text' => str_repeat('a', 1001), 'cards' => []]]]],
            [['cards' => [], 'steps' => array_fill(0, 31, $steps[0])]],
            array_fill(0, 21, $panels[0]),
        ] as $refused) {
            $this->patchJson($url, ['instructions' => $refused])->assertStatus(422);
        }
        $this->patchJson($url, ['instructions' => []])->assertOk()->assertJsonPath('board.instructions', []);
    }

    public function test_a_spacer_is_kept_with_its_links(): void
    {
        $this->logIn();
        $board = $this->postJson('/api/v2/dashboard/boards', ['name' => 'Mine'])->assertOk()->json('board.id');
        $card = fn (array $fields) => $this->postJson('/api/v2/dashboard/cards', $fields + ['board_id' => $board]);
        $note = $card(['card_type' => 'note'])->assertOk()->json('card.id');
        $spacer = $card(['card_type' => 'spacer', 'content' => []])->assertOk()->json('card.id');

        $this->postJson('/api/v2/dashboard/arrows', ['source' => ['card_id' => $note, 'side' => 'bottom'], 'target' => ['card_id' => $spacer, 'side' => 'top'], 'label' => null, 'pass' => null, 'style' => ['color' => 'soft', 'dashed' => true, 'heads' => 'none'], 'board_id' => $board])->assertOk();
        // As thin as the page lets it be
        $this->postJson('/api/v2/dashboard/cards/layout', ['board_id' => $board, 'cards' => [['id' => $note, 'x' => 0, 'y' => 0, 'width' => 200, 'height' => 200], ['id' => $spacer, 'x' => 0, 'y' => 200, 'width' => 200, 'height' => 20]]])->assertOk();
        $this->assertSame(20, BattlenetDashboardCard::find($spacer)->height);
        $card(['card_type' => 'spacer', 'content' => ['text' => 'No']])->assertStatus(422);
    }

    // Friend Tracker's are still to be recorded
    public function test_every_example_board_has_its_two_videos(): void
    {
        $videos = config('dashboard_tutorials.videos');
        foreach (array_keys(array_diff_key(config('site_dashboard'), ['manual' => 1, 'workflow' => 1, 'friend-tracker' => 1])) as $board) {
            $name = preg_replace('/-manual$/', '', $board);
            foreach (['use' => "use-$name", 'build' => "board-$name"] as $category => $key) {
                $this->assertSame([$category, config("site_dashboard.$name.twin") ?? $name], [$videos[$key]['category'] ?? null, $videos[$key]['board'] ?? null], "$key is in config/dashboard_tutorials.php");
            }
        }
        $this->assertSame([], array_diff(array_column($videos, 'category'), array_keys(config('dashboard_tutorials.categories'))));
    }

    public function test_the_link_cards_board_has_one_style(): void
    {
        $page = $this->get('/Dashboard/Examples?board=link-cards')->assertOk();
        $this->assertNull($page->viewData('board')['styles']);
        foreach (['link-cards', 'duo', 'duo-manual'] as $board) {
            $boards = $this->get("/Dashboard/Examples?board=$board")->viewData('boards');
            $this->assertCount(1, array_filter($boards, fn ($item) => $item['id'] === 'link-cards'), $board);
        }
    }

    public function test_an_example_board_is_in_the_viewers_language(): void
    {
        app()->setLocale('de');
        $board = (new \ReflectionMethod(DashboardController::class, 'siteBoard'))->invoke(app(DashboardController::class), 'fair-matchmaking-manual');
        $german = json_decode(file_get_contents(lang_path('de.json')), true);

        $this->assertSame($german['Is Matchmaking Fair?'], $board['name']);
        $this->assertSame($german['Pick the game types.'], $board['instructions'][0]['steps'][0]['text']);
        $this->assertContains($german['How Common Each Team Setup Is'], array_map(fn ($card) => $card['filters']->recipe['name'] ?? null, $board['cards']));
        $this->assertContains($german['And in your own games?'], array_map(fn ($card) => $card['content']['text'] ?? null, $board['cards']));
    }
}
