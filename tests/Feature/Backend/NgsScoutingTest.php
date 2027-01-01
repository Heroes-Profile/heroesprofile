<?php

namespace Tests\Feature\Backend;

use App\Models\BattlenetAccount;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Characterization\SeedFixtures;
use Tests\Feature\FeatureTestCase;

/** The NGS scouting report, each number counted again here from the seeded NGS replays. */
class NgsScoutingTest extends FeatureTestCase
{
    use SeedFixtures;

    private const RECENT_PLAYER = 3989635;

    private const YOUR_TEAM = 'Team Happy Cloud';

    public static function teams(): array
    {
        return array_map(fn ($team) => [$team], [
            self::NGS_TEAM => self::NGS_TEAM, 'Team Happy Cloud' => 'Team Happy Cloud', 'Quaranteam' => 'Quaranteam', 'CPogX Fanclub' => 'CPogX Fanclub',
            'Tiny Dancers' => 'Tiny Dancers', 'Die for Vision' => 'Die for Vision', 'T@inted Orphans' => 'T@inted Orphans',
        ]);
    }

    private function report(array $input): array
    {
        return $this->postJson('/api/v2/esports/ngs/scouting', $input + ['season' => self::NGS_SEASON])->assertOk()->json();
    }

    /** One row a player a game: theirs has their team's id */
    private function rows(string $team): Collection
    {
        $ids = DB::table('heroesprofile_ngs.teams')->where('team_name', $team)->where('season', self::NGS_SEASON)->pluck('team_id')->map(fn ($id) => (string) $id)->all();
        $replays = DB::table('heroesprofile_ngs.player')->whereIn('team_name', $ids)->pluck('replayID')->unique();

        return DB::table('heroesprofile_ngs.player as p')->join('heroesprofile_ngs.replay as r', 'r.replayID', '=', 'p.replayID')
            ->join('heroesprofile.heroes as h', 'h.id', '=', 'p.hero')->whereIn('p.replayID', $replays)
            ->get(['p.replayID', 'p.blizz_id', 'p.team', 'p.winner', 'p.team_name', 'h.name as hero', 'r.first_pick', 'r.game_map', 'r.game_date'])
            ->map(fn ($row) => (object) [...(array) $row, 'theirs' => in_array((string) $row->team_name, $ids, true)]);
    }

    #[DataProvider('teams')]
    public function test_the_numbers_match_the_games(string $team): void
    {
        $data = $this->report(['team' => $team]);
        $rows = $this->rows($team);
        $theirs = $rows->where('theirs', true);
        $games = $theirs->unique('replayID');
        $this->assertGreaterThan(0, $games->count());

        $this->assertSame($games->count(), $data['games']);
        $this->assertSame($games->where('winner', 1)->count(), $data['overview']['wins']);
        $first = $games->filter(fn ($game) => (int) $game->first_pick === (int) $game->team);
        $this->assertSame([$first->count(), $first->where('winner', 1)->count()], [$data['overview']['first_pick']['games'], $data['overview']['first_pick']['wins']]);
        $this->assertSame($games->sortByDesc('game_date')->pluck('winner')->take(10)->map(fn ($won) => (bool) $won)->values()->all(), array_column($data['overview']['last'], 'won'));

        // Bans: a hero once a game, by the side that made them
        $sides = $games->pluck('team', 'replayID');
        $names = DB::table('heroesprofile.heroes')->pluck('name', 'id');
        $bans = DB::table('heroesprofile_ngs.replay_bans')->whereIn('replayID', $sides->keys())->where('hero', '>', 0)->get()->unique(fn ($ban) => "$ban->replayID|$ban->team|$ban->hero");
        foreach (['by' => true, 'against' => false] as $key => $own) {
            $counted = $bans->filter(fn ($ban) => ((int) $ban->team === (int) $sides[$ban->replayID]) === $own)->countBy(fn ($ban) => $names[$ban->hero]);
            $this->assertNotEmpty($data['bans'][$key]);
            foreach ($data['bans'][$key] as $row) {
                $this->assertSame($counted[$row['hero']['name']], $row['games'], "{$row['hero']['name']} banned $key");
            }
            $this->assertSame($counted->max(), $data['bans'][$key][0]['games']);
        }

        // Ban these: how often they had it, out of the games it was there for them to take
        foreach ($data['targets'] as $row) {
            $hero = $row['hero']['name'];
            $with = $theirs->where('hero', $hero);
            $this->assertSame([$with->count(), $with->where('winner', 1)->count()], [$row['games'], $row['wins']], $hero);
            $gone = $bans->filter(fn ($ban) => $names[$ban->hero] === $hero)->pluck('replayID')->merge($rows->where('theirs', false)->where('hero', $hero)->pluck('replayID'))->unique();
            $this->assertSame($games->count() - $gone->count(), $row['open'], $hero);
            $this->assertSame($row['games'], array_sum($row['players']));
        }

        // Players
        $this->assertSame($theirs->unique('blizz_id')->count(), count($data['players']));
        foreach ($data['players'] as $player) {
            $own = $theirs->where('blizz_id', $player['blizz_id']);
            $this->assertSame([$own->count(), $own->where('winner', 1)->count(), $own->unique('hero')->count()], [$player['games'], $player['wins'], $player['different_heroes']], $player['battletag']);
            foreach ($player['heroes'] as $row) {
                $this->assertSame($own->where('hero', $row['hero']['name'])->count(), $row['games']);
            }
        }

        // Maps, and the heroes that beat them
        $maps = DB::table('heroesprofile.maps')->pluck('name', 'map_id');
        $this->assertSame($games->count(), array_sum(array_column($data['maps'], 'games')));
        foreach ($data['maps'] as $row) {
            $on = $games->filter(fn ($game) => $maps[(int) $game->game_map] === $row['map']['name']);
            $this->assertSame([$on->count(), $on->where('winner', 1)->count()], [$row['games'], $row['wins']], $row['map']['name']);
        }
        foreach ($data['beat']['heroes'] as $row) {
            $faced = $rows->where('theirs', false)->where('hero', $row['hero']['name']);
            $this->assertSame([$faced->count(), $faced->where('winner', 1)->count()], [$row['games'], $row['wins']], $row['hero']['name']);
        }
        $this->assertSame($games->where('winner', 0)->sortByDesc('game_date')->pluck('replayID')->take(6)->values()->all(), array_column($data['beat']['losses'], 'replayID'));
    }

    public function test_maps_are_set_beside_your_own_team(): void
    {
        $mine = collect($this->report(['team' => self::YOUR_TEAM])['maps'])->keyBy('map.name');
        $data = $this->report(['team' => self::NGS_TEAM, 'mine' => self::YOUR_TEAM]);
        $this->assertSame(self::YOUR_TEAM, $data['mine']);
        foreach ($data['maps'] as $row) {
            $this->assertSame($mine[$row['map']['name']]['wins'] ?? 0, $row['mine']['wins']);
            $this->assertSame($mine[$row['map']['name']]['games'] ?? 0, $row['mine']['games']);
            // One game each says nothing
            if ($row['games'] + $row['mine']['games'] < 3) {
                $this->assertNull($row['advice']);
            }
        }
        // They lost every game on a map you won every game on: aim for it; the other way round, ban it
        [$aim, $ban] = DB::table('heroesprofile_ngs.replay')->whereIn('replayID', [4777, 4778, 4779, 4780, 4781])->orderBy('replayID')->pluck('game_map', 'replayID')->pipe(fn ($maps) => [$maps[4780], $maps[4781]]);
        DB::table('heroesprofile_ngs.replay')->where('replayID', 4779)->update(['game_map' => $aim]);
        DB::table('heroesprofile_ngs.replay')->whereIn('replayID', [4777, 4778])->update(['game_map' => $ban]);
        $names = DB::table('heroesprofile.maps')->pluck('name', 'map_id');
        $advice = collect($this->report(['team' => self::NGS_TEAM, 'mine' => self::YOUR_TEAM])['maps'])->pluck('advice', 'map.name');
        $this->assertSame('ban', $advice[$names[$ban]]);
        $this->assertSame('aim', $advice[$names[$aim]]);
    }

    public function test_the_draft_is_each_teams_own_turns(): void
    {
        $this->assertSame(['games' => 0, 'rows' => []], $this->report(['team' => self::NGS_TEAM])['draft']);

        $replay = self::NGS_REPLAY_ID;
        $theirs = $this->rows(self::NGS_TEAM)->where('replayID', $replay)->where('theirs', true);
        $side = (int) $theirs->first()->team;
        $picks = DB::table('heroesprofile_ngs.player')->where('replayID', $replay)->get(['team', 'hero'])->groupBy('team')->map(fn ($rows) => $rows->pluck('hero')->all());
        $bans = DB::table('heroesprofile_ngs.replay_bans')->where('replayID', $replay)->get(['team', 'hero'])->groupBy('team')->map(fn ($rows) => $rows->pluck('hero')->all());
        // Each side in turn, one ban missed at the start, and numbers with holes as skipped rows leave them
        $order = [['0', 0]];
        foreach (range(0, 2) as $turn) {
            array_push($order, ['0', $bans[1 - $side][$turn]], ['0', $bans[$side][$turn]]);
        }
        foreach (range(0, 4) as $turn) {
            array_push($order, ['1', $picks[$side][$turn]], ['1', $picks[1 - $side][$turn]]);
        }
        DB::table('heroesprofile_ngs.replay_draft_order')->insert(array_map(fn ($row, $index) => ['replayID' => $replay, 'pick_number' => $index * 2, 'type' => $row[0], 'player_slot' => 0, 'hero' => $row[1]], $order, array_keys($order)));

        $draft = $this->report(['team' => self::NGS_TEAM])['draft'];
        $this->assertSame(1, $draft['games']);
        $of = fn (string $kind) => array_values(array_map(fn ($row) => $row['heroes'][0]['hero']['id'], array_filter($draft['rows'], fn ($row) => $row['kind'] === $kind)));
        $this->assertEquals($bans[$side], $of('ban'));
        $this->assertEquals($picks[$side], $of('pick'));
        $this->assertSame([1, 2, 3, 1, 2, 3, 4, 5], array_column($draft['rows'], 'number'));
    }

    /** What a seeded NGS player's team has played, while the seeded Storm League games are recent */
    private function recent(): array
    {
        $this->travelTo('2026-12-15 00:00:00');

        return $this->postJson('/api/v2/esports/ngs/scouting/storm-league', ['team' => 'Sky5', 'season' => self::NGS_SEASON])->assertOk()->json('players');
    }

    public function test_recent_storm_league_games(): void
    {
        $shown = $this->recent()[self::RECENT_PLAYER];
        $games = DB::table('heroesprofile.player as p')->join('heroesprofile.replay as r', 'r.replayID', '=', 'p.replayID')->where('p.blizz_id', self::RECENT_PLAYER)
            ->where('r.region', 1)->where('r.game_type', 5)->where('r.game_date', '>=', now()->subDays(90))->get(['p.winner']);
        $this->assertGreaterThan(0, $games->count());
        $this->assertSame($games->count(), $shown['games']);
        $this->assertSame($games->where('winner', 1)->count(), array_sum(array_column($shown['heroes'], 'wins')));
    }

    public function test_a_private_players_storm_league_games_are_left_out(): void
    {
        (new BattlenetAccount)->forceFill(['battlenet_accounts_id' => 990001, 'battlenet_id' => 990001, 'battletag' => 'Hidden#1', 'blizz_id' => self::RECENT_PLAYER, 'region' => 1, 'private' => 1, 'battlenet_access_token' => 'x', 'remember_token' => 'x'])->save();
        Cache::memo()->forget('restricted_account_keys_all_regions');
        $players = $this->recent();
        Cache::memo()->forget('restricted_account_keys_all_regions');
        $this->assertNotEmpty($players);
        $this->assertArrayNotHasKey(self::RECENT_PLAYER, $players);
    }

    public function test_an_unknown_team_or_a_bad_season(): void
    {
        $this->assertSame(0, $this->report(['team' => 'No Such Team'])['games']);
        $this->postJson('/api/v2/esports/ngs/scouting', ['season' => self::NGS_SEASON])->assertStatus(422);
        $this->postJson('/api/v2/esports/ngs/scouting', ['team' => self::NGS_TEAM, 'season' => 999])->assertStatus(422);
    }
}
