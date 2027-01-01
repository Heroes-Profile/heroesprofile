<?php

namespace Tests\Feature\Backend;

use App\Models\BattlenetAccount;
use App\Models\BattlenetDashboardAccount;
use App\Models\BattlenetDashboardArrow;
use App\Models\BattlenetDashboardBoard;
use App\Models\BattlenetDashboardCard;
use App\Models\BattlenetPublishedBoard;
use App\Support\PublishedBoard;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Characterization\SeedFixtures;
use Tests\Feature\FeatureTestCase;

/** The list of published boards, a board's own page, and saving one */
class PublicBoardsTest extends FeatureTestCase
{
    use SeedFixtures;

    private const OWNER = 900075;

    private const VIEWER = 900076;

    protected function tearDown(): void
    {
        foreach (['battlenet_published_boards', 'battlenet_dashboard_accounts', 'battlenet_dashboard_arrows', 'battlenet_dashboard_cards', 'battlenet_dashboard_boards'] as $table) {
            DB::connection('heroesprofile')->table($table)->whereIn('battlenet_accounts_id', [self::OWNER, self::VIEWER])->delete();
        }
        parent::tearDown();
    }

    private function publish(string $name, array $form = []): BattlenetPublishedBoard
    {
        $card = fn (int $id, string $type, array $content) => ['id' => $id, 'card_type' => $type, 'position' => $id, 'x' => 0, 'y' => 0, 'width' => 200, 'height' => 200, 'opacity' => 100, 'scale' => 100, 'load_mode' => 'smart', 'filters' => [], 'content' => $content];
        $board = new BattlenetPublishedBoard(['board_id' => random_int(900000000, 999999999), 'battlenet_accounts_id' => self::OWNER, 'waiting_at' => now()]);
        $board->waiting = PublishedBoard::copy($form + ['name' => $name, 'description' => 'About zzboards', 'tags' => ['fun'], 'hero' => 'Abathur', 'keep_players' => false], [
            'home' => null, 'spots' => [],
            // 99 was deleted
            'instructions' => [['x' => 5, 'y' => 6, 'cards' => [1, 99], 'steps' => [['text' => 'Look', 'cards' => [2]]]]],
            'cards' => [$card(1, 'block_player', ['player' => ['battletag' => 'Owner', 'blizz_id' => 5, 'region' => 1]]), $card(2, 'note', ['text' => "Words of $name"])],
            'arrows' => [
                ['id' => 1, 'source' => ['card_id' => 1, 'side' => 'right'], 'target' => ['card_id' => 2, 'side' => 'left'], 'label' => null, 'pass' => null, 'style' => config('dashboard.arrows.style')],
                ['id' => 2, 'source' => ['card_id' => 2, 'side' => 'right'], 'target' => ['x' => 50, 'y' => 60], 'label' => null, 'pass' => null, 'style' => config('dashboard.arrows.style')],
            ],
        ], ['Abathur'], []);
        $board->save();

        return $board;
    }

    private function names(array $filters = []): array
    {
        return $this->getJson('/api/v2/dashboard/published?'.http_build_query($filters + ['search' => 'zzboards']))->assertOk()->json('boards.*.name');
    }

    public function test_the_list_has_approved_boards_by_its_filters(): void
    {
        $first = $this->publish('Bravo');
        $this->assertSame([], $this->names());
        $first->approve();
        $this->travel(1)->minutes();
        $this->publish('Alpha', ['tags' => ['meta', 'bans']])->approve();

        $this->assertSame(['Alpha', 'Bravo'], $this->names());
        $this->assertSame(['Bravo'], $this->names(['tag' => 'fun']));
        $this->assertSame(['Alpha'], $this->names(['tag' => 'bans', 'style' => 'manual']));
        $this->assertSame([], $this->names(['style' => 'workflow']));
        $this->assertSame([], $this->names(['hero' => 'Abathur']));
        $this->assertSame(['Bravo'], $this->names(['search' => 'words of bravo']));
        $this->assertSame([], $this->names(['search' => '%zzboards%']));
        $this->assertSame(['Alpha', 'Bravo'], $this->names(['sort' => 'name']));
        $this->get('/Dashboard/Boards?search=zzboards')->assertOk()->assertSee('Bravo');

        // A banned account's boards are gone while it's banned
        $ban = BattlenetDashboardAccount::forAccount(self::OWNER);
        $ban->forceFill(['banned_at' => now()])->save();
        $this->assertSame([], $this->names());
        $this->get("/Dashboard/Boards/{$first->published_id}")->assertNotFound();
        $ban->forceFill(['banned_at' => null])->save();

        // Nobody is logged in
        $this->get("/Dashboard/Boards/{$first->published_id}")->assertOk()->assertSee('Bravo')->assertDontSee('noindex');
        $this->postJson("/api/v2/dashboard/published/{$first->published_id}/copy")->assertRedirect();
    }

    public function test_saving_one_makes_it_the_viewers(): void
    {
        $published = $this->publish('Mine');
        $this->actingAs((new BattlenetAccount)->forceFill(['battlenet_accounts_id' => self::VIEWER, 'battlenet_id' => 1, 'battletag' => 'Viewer#1', 'blizz_id' => 9, 'region' => 2, 'patreon' => 0, 'private' => 0]));
        $this->postJson("/api/v2/dashboard/published/{$published->published_id}/copy")->assertNotFound();
        $published->approve();

        $id = $this->postJson("/api/v2/dashboard/published/{$published->published_id}/copy")->assertOk()->json('board.id');
        $board = BattlenetDashboardBoard::findOrFail($id);
        $cards = BattlenetDashboardCard::where('board_id', $id)->orderBy('position')->get();
        $arrows = BattlenetDashboardArrow::where('board_id', $id)->orderBy('arrow_id')->get();
        $ids = $cards->modelKeys();

        $this->assertSame([self::VIEWER, $published->published_id], [$board->battlenet_accounts_id, $board->copied_from]);
        $this->assertSame(9, $cards[0]->content['player']['blizz_id']);
        $this->assertSame($ids, [$arrows[0]->source_card_id, $arrows[0]->target_card_id]);
        $this->assertSame([null, 50], [$arrows[1]->target_card_id, $arrows[1]->target_x]);
        $this->assertEquals([['x' => 5, 'y' => 6, 'cards' => [$ids[0]], 'steps' => [['text' => 'Look', 'cards' => [$ids[1]]]]]], $board->instructions);
    }
}
