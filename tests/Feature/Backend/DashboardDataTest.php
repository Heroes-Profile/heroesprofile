<?php

namespace Tests\Feature\Backend;

use App\Models\BattlenetAccount;
use App\Support\GameLength;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Characterization\SeedFixtures;
use Tests\Feature\FeatureTestCase;

/**
 * The dashboard's cards say what's true: each number is counted again here from the seeded replay, player and scores
 * rows in MySQL, while the cards read ClickHouse. Cards, recipes and boards come from the config, so a new one is
 * checked from the day it's added.
 */
class DashboardDataTest extends FeatureTestCase
{
    use SeedFixtures;

    private const GAME_TYPES = ['qm' => 1, 'ud' => 2, 'hl' => 3, 'tl' => 4, 'sl' => 5, 'ar' => 6];

    private const FRIEND = ['battletag' => 'Synchro', 'blizz_id' => 6317051, 'region' => 1];

    /** Cards with nothing in the seed data to show, with why */
    private const NO_DATA = [];

    /** @var array<string, Collection> the raw games, once a run */
    private static array $games = [];

    private static function player(): array
    {
        return ['battletag' => self::PLAYER_BATTLETAG, 'blizz_id' => self::PLAYER_BLIZZ_ID, 'region' => self::PLAYER_REGION];
    }

    private function raw(callable $where, string $key): Collection
    {
        return self::$games[$key] ??= $where(DB::table('player')
            ->join('replay', 'replay.replayID', '=', 'player.replayID')
            ->join('scores', fn ($join) => $join->on('scores.replayID', '=', 'player.replayID')->on('scores.battletag', '=', 'player.battletag'))
            ->join('heroes', 'heroes.id', '=', 'player.hero')
            ->join('maps', 'maps.map_id', '=', 'replay.game_map')
            ->whereExists(fn ($query) => $query->from('talents')->whereColumn('talents.replayID', 'player.replayID')->whereColumn('talents.battletag', 'player.battletag'))
            ->whereNotIn('replay.replayID', DB::table('replay_duplicates')->select('replayID')))
            ->get(['scores.*', 'player.team', 'player.winner', 'player.stack_size', 'player.blizz_id', 'heroes.name as hero', 'heroes.new_role as role',
                'maps.name as map', 'replay.game_type', 'replay.game_date', 'replay.game_length', 'replay.game_version', 'replay.region'])
            // Without the wait before the gates open, as the site counts it
            ->each(fn ($game) => $game->game_length = GameLength::played($game->game_length, $game->game_type));
    }

    /** The seeded player's games */
    private function ownGames(array $player = []): Collection
    {
        $player = $player ?: self::player();

        return $this->raw(fn ($query) => $query->where('player.blizz_id', $player['blizz_id'])->where('replay.region', $player['region'])
            ->whereIn('replay.game_type', self::GAME_TYPES), 'player '.$player['blizz_id']);
    }

    /** Everyone's Storm League games on the seeded patch, those with all ten players */
    private function everyonesGames(): Collection
    {
        return self::$games['everyone, full games'] ??= $this->raw(fn ($query) => $query->where('replay.game_version', self::NEWEST_GAME_VERSION)
            ->where('replay.game_type', self::GAME_TYPES['sl']), 'everyone')->groupBy('replayID')->filter(fn ($game) => $game->count() === 10)->flatten(1);
    }

    /** What a stat's name says, counted from raw games */
    private function stat(Collection $games, string $stat): float|int|null
    {
        $wins = $games->where('winner', 1)->count();
        [$how, $column] = [strstr($stat, '_', true), substr(strstr($stat, '_') ?: '', 1)];

        return match (true) {
            $stat === 'games_played', $stat === 'games' => $games->count(),
            $stat === 'wins' => $wins,
            $stat === 'losses' => $games->count() - $wins,
            $stat === 'win_rate' => 100 * $wins / $games->count(),
            $stat === 'kda' => $games->sum('takedowns') / max(1, $games->sum('deaths')),
            $stat === 'kdr' => $games->sum('kills') / max(1, $games->sum('deaths')),
            $how === 'avg' => $games->whereNotNull($column)->avg($column),
            $how === 'sum' => $games->sum($column),
            $how === 'max' => $games->max($column),
        };
    }

    private function assertStat(float|int|null $expected, mixed $shown, string $what): void
    {
        if ($expected === null) {
            $this->assertNull($shown, "$what has a number, but no game has one");

            return;
        }
        $this->assertNotNull($shown, "$what shows nothing");
        $this->assertEqualsWithDelta($expected, (float) $shown, 0.0051, $what);
    }

    private static function cards(callable $where): array
    {
        $cards = array_filter((require __DIR__.'/../../../config/dashboard.php')['cards'], $where);

        return array_map(fn ($key) => [$key], array_combine(array_keys($cards), array_keys($cards)));
    }

    // The combined stats query: your stats by hero, map and role

    public static function statsCards(): array
    {
        return self::cards(fn ($card) => ($card['source'] ?? null) === 'stats');
    }

    #[DataProvider('statsCards')]
    public function test_player_stat_card(string $type): void
    {
        $card = config("dashboard.cards.$type");
        $games = $this->ownGames()->groupBy($card['group'])->sortByDesc(fn ($games) => $games->count())->take(5);
        $this->assertNotEmpty($games);

        $shown = $this->postJson('/api/v2/dashboard/stats', ['requests' => [
            [...Arr::except(self::player(), 'battletag'), 'id' => '0', 'group' => $card['group'], 'keys' => $games->keys()->all(), 'stats' => [$card['value']]],
        ]])->assertOk()->json('results.0');

        $this->assertEqualsCanonicalizing($games->keys()->all(), array_keys($shown), 'A row for each '.$card['group'].' asked for and no other');
        foreach ($games as $key => $own) {
            $this->assertStat($this->stat($own, $card['value']), $shown[$key][$card['value']], "{$card['title']}, $key");
        }
    }

    /** A board sends every card's ask together: each gets its own answer, whatever they are grouped and filtered by */
    public function test_stats_asked_together_answer_each_card(): void
    {
        $filters = ['none' => [], 'hero' => ['game_type' => ['ar']], 'map' => ['game_type' => ['sl']], 'role' => ['start_date' => '2023-01-01', 'end_date' => '2023-12-31']];
        foreach ([['none'], ['none', 'hero'], ['map', 'role'], ['none', 'hero', 'map', 'role']] as $groups) {
            $asks = array_map(fn ($group) => [...Arr::except(self::player(), 'battletag'), ...$filters[$group], 'id' => $group, 'group' => $group, 'keys' => null, 'stats' => ['games_played', 'win_rate']], $groups);
            $results = $this->postJson('/api/v2/dashboard/stats', ['requests' => $asks])->assertOk()->json('results');

            foreach ($groups as $group) {
                $games = $this->ownGames()->filter(fn ($game) => match ($group) {
                    'none' => true,
                    'hero' => $game->game_type === self::GAME_TYPES['ar'],
                    'map' => $game->game_type === self::GAME_TYPES['sl'],
                    'role' => $game->game_date >= '2023-01-01' && $game->game_date < '2024-01-01',
                });
                $expected = $games->groupBy($group === 'none' ? fn () => '_' : $group);
                $this->assertEqualsCanonicalizing($expected->keys()->all(), array_keys($results[$group]), "$group asked with ".implode(', ', $groups));
                foreach ($expected as $key => $own) {
                    foreach (['games_played', 'win_rate'] as $stat) {
                        $this->assertStat($this->stat($own, $stat), $results[$group][$key][$stat], "$stat, $group $key");
                    }
                }
            }
        }
    }

    // Cards with one number off the player pages' endpoints

    public static function playerCards(): array
    {
        return [
            'Win Rate' => ['profile_win_rate', fn ($games, $count) => $count($games, 'win_rate')],
            'Wins' => ['profile_wins', fn ($games, $count) => $count($games, 'wins')],
            'Losses' => ['profile_losses', fn ($games, $count) => $count($games, 'losses')],
            'KDA' => ['profile_kda', fn ($games, $count) => $count($games, 'kda')],
            'KDR' => ['profile_kdr', fn ($games, $count) => $count($games, 'kdr')],
            'First To Ten' => ['profile_first_to_ten', fn ($games, $count) => $count($games->where('first_to_ten', 1), 'win_rate')],
            'Second To Ten' => ['profile_second_to_ten', fn ($games, $count) => $count($games->where('first_to_ten', '===', 0), 'win_rate')],
            'MVP Rate' => ['profile_mvp_rate', fn ($games) => 100 * $games->where('match_award', '1')->count() / $games->count()],
            'Bruiser' => ['profile_bruiser_win_rate', fn ($games, $count) => $count($games->where('role', 'Bruiser'), 'win_rate')],
            'Healer' => ['profile_healer_win_rate', fn ($games, $count) => $count($games->where('role', 'Healer'), 'win_rate')],
            'Melee Assassin' => ['profile_melee_assassin_win_rate', fn ($games, $count) => $count($games->where('role', 'Melee Assassin'), 'win_rate')],
            'Ranged Assassin' => ['profile_ranged_assassin_win_rate', fn ($games, $count) => $count($games->where('role', 'Ranged Assassin'), 'win_rate')],
            'Support' => ['profile_support_win_rate', fn ($games, $count) => $count($games->where('role', 'Support'), 'win_rate')],
            'Tank' => ['profile_tank_win_rate', fn ($games, $count) => $count($games->where('role', 'Tank'), 'win_rate')],
            'Solo' => ['profile_solo_win_rate', fn ($games, $count) => $count($games->whereIn('stack_size', [0, 1], true), 'win_rate')],
            'Duo' => ['profile_duo_win_rate', fn ($games, $count) => $count($games->where('stack_size', 2), 'win_rate')],
            'Three' => ['profile_three_stack_win_rate', fn ($games, $count) => $count($games->where('stack_size', 3), 'win_rate')],
            'Four' => ['profile_four_stack_win_rate', fn ($games, $count) => $count($games->where('stack_size', 4), 'win_rate')],
            'Five' => ['profile_five_stack_win_rate', fn ($games, $count) => $count($games->where('stack_size', 5), 'win_rate')],
            'Match History games' => ['player_match_history_games', fn ($games) => $games->count()],
        ];
    }

    #[DataProvider('playerCards')]
    public function test_player_card(string $type, callable $expected): void
    {
        $count = fn (Collection $games, string $stat) => $this->stat($games, $stat);
        $this->assertStat($expected($this->ownGames(), $count), $this->shown($type, self::player()), config("dashboard.cards.$type.title"));

        // And with a filter picked
        $aram = $this->ownGames()->where('game_type', self::GAME_TYPES['ar']);
        $this->assertStat($expected($aram, $count), $this->shown($type, ['game_type' => ['ar']] + self::player()), config("dashboard.cards.$type.title").' in ARAM');
    }

    /** What a card asks for and picks out of the answer, as DashboardStatCard and DashboardValueCard do */
    private function shown(string $type, array $filters, ?string $row = null): mixed
    {
        $card = config("dashboard.cards.$type");
        $data = $this->answer($card, $filters);
        if (isset($card['rows'])) {
            $list = $card['rows'] === '' ? $data : data_get($data, $card['rows']);
            $data = collect($list)->first(fn ($item) => data_get($item, $card['row_key']) == $row);
        }
        if (str_starts_with($card['value'], '-1.')) {
            return data_get(end($data), substr($card['value'], 3));
        }

        return data_get($data, $card['value']);
    }

    private function answer(array $card, array $filters): mixed
    {
        $patch = empty($card['global']) ? [] : ['timeframe_type' => 'minor', 'timeframe' => [self::NEWEST_GAME_VERSION]];

        return $this->postJson($card['endpoint'], $filters + ($card['default_filters'] ?? []) + ($card['params'] ?? []) + $patch)->assertOk()->json();
    }

    public function test_matchup_cards(): void
    {
        $own = $this->ownGames()->keyBy('replayID');
        $others = DB::table('player')->join('heroes', 'heroes.id', '=', 'player.hero')->whereIn('replayID', $own->keys())->where('blizz_id', '!=', self::PLAYER_BLIZZ_ID)
            ->get(['replayID', 'team', 'heroes.name as hero']);

        foreach (['ally' => true, 'enemy' => false] as $side => $same) {
            $games = $others->filter(fn ($other) => ($other->team === $own[$other->replayID]->team) === $same)->where('hero', self::PLAYER_HERO)->pluck('replayID');
            $this->assertNotEmpty($games);
            // Two of them on one side in old ARAM games count twice, as on the Matchups page
            $played = $games->map(fn ($id) => $own[$id]);
            $this->assertStat($played->count(), $this->shown("player_matchups_{$side}_games_played", self::player(), self::PLAYER_HERO), "$side games");
            $this->assertStat($this->stat($played, 'win_rate'), $this->shown("player_matchups_{$side}_win_rate", self::player(), self::PLAYER_HERO), "$side win rate");
        }
    }

    // Everyone's numbers

    public function test_global_hero_cards(): void
    {
        $games = $this->everyonesGames();
        $replays = $games->pluck('replayID')->unique();
        foreach ($games->groupBy('hero')->sortByDesc(fn ($games) => $games->count())->take(5) as $hero => $played) {
            $this->assertStat($played->count(), $this->shown('global_hero_games_played', [], $hero), "Games, $hero");
            $this->assertStat($this->stat($played, 'win_rate'), $this->shown('global_hero_win_rate', [], $hero), "Win rate, $hero");
            $bans = DB::table('replay_bans')->join('heroes', 'heroes.id', '=', 'replay_bans.hero')->whereIn('replayID', $replays)->where('heroes.name', $hero)->count();
            $this->assertStat(100 * $bans / $replays->count(), $this->shown('global_hero_ban_rate', [], $hero), "Ban rate, $hero");
            $this->assertStat(100 * ($played->count() + $bans) / $replays->count(), $this->shown('global_hero_popularity', [], $hero), "Popularity, $hero");
        }
    }

    public function test_global_map_cards(): void
    {
        $hero = $this->everyonesGames()->countBy('hero')->sortDesc()->keys()->first();
        foreach ($this->everyonesGames()->where('hero', $hero)->groupBy('map') as $map => $played) {
            $this->assertStat($played->count(), $this->shown('global_maps_games_played', ['hero' => $hero], $map), "Games, $hero on $map");
            $this->assertStat($this->stat($played, 'win_rate'), $this->shown('global_maps_win_rate', ['hero' => $hero], $map), "Win rate, $hero on $map");
        }
    }

    public function test_global_matchup_cards(): void
    {
        $games = $this->everyonesGames();
        $hero = $games->countBy('hero')->sortDesc()->keys()->first();
        $own = $games->where('hero', $hero)->keyBy('replayID');
        foreach (['ally' => true, 'enemy' => false] as $side => $same) {
            $with = $games->filter(fn ($game) => $game->hero !== $hero && isset($own[$game->replayID]) && ($own[$game->replayID]->team === $game->team) === $same);
            $other = $with->countBy('hero')->sortDesc()->keys()->first();
            $wins = $own->only($with->where('hero', $other)->pluck('replayID')->all());
            // Against: the enemy's win rate, as the card's title has it
            $rate = $this->stat($wins, 'win_rate');
            $this->assertStat($same ? $rate : 100 - $rate, $this->shown("global_matchups_$side", ['hero' => $hero], $other), "$hero, $side $other");
        }
    }

    // Every card that asks an endpoint gets an answer with something in it

    public static function endpointCards(): array
    {
        return self::cards(fn ($card) => ! empty($card['endpoint']));
    }

    #[DataProvider('endpointCards')]
    public function test_card_has_data(string $type): void
    {
        if (isset(self::NO_DATA[$type])) {
            $this->markTestSkipped(self::NO_DATA[$type]);
        }
        $card = config("dashboard.cards.$type");
        $filters = array_intersect_key([
            'hero' => ! empty($card['global']) ? self::HERO : self::PLAYER_HERO, 'game_map' => self::MAP, 'role' => 'Healer', 'division' => self::NGS_DIVISION,
        ], array_flip(array_diff($card['filters'], $card['optional'] ?? [])));
        if ($card['subject'] === 'player' || in_array('player', $card['filters'], true)) {
            $filters += self::player();
        }
        if (in_array('season', $card['filters'], true) && $card['subject'] === 'none' && ! in_array('player', $card['filters'], true)) {
            $filters['season'] = match (true) {
                str_contains($type, 'ngs') => self::NGS_SEASON, str_contains($type, 'ccl') => self::CCL_SEASON,
                str_contains($type, 'mcl') => self::MCL_SEASON, str_contains($type, 'nutcup') => self::NUTCUP_SEASON, default => self::HI_SEASON,
            };
        }
        if (in_array('player_mmr', [$card['page']], true)) {
            $filters['game_type'] = ['sl'];
        }

        $data = $this->answer($card, $filters);
        $this->assertNotSame('failure to validate inputs', data_get($data, 'status'), json_encode($data));
        if (isset($card['value']) && ! isset($card['rows'])) {
            $this->assertNotNull($this->shown($type, $filters), "{$card['title']} has no {$card['value']}");
        } elseif (isset($card['rows'])) {
            $rows = $card['rows'] === '' ? $data : data_get($data, $card['rows']);
            $this->assertNotEmpty($rows);
            $this->assertNotNull(data_get(collect($rows)->first(), $card['row_key']));
            $this->assertTrue(collect($rows)->contains(fn ($row) => data_get($row, $card['value']) !== null), "{$card['title']} has no {$card['value']}");
        } else {
            $this->assertNotEmpty(isset($card['data_path']) ? data_get($data, $card['data_path']) : $data);
        }
    }

    // Recipes

    private function recipe(array $recipe, array $filters, bool $player): array
    {
        $this->actingAs((new BattlenetAccount)->forceFill(['battlenet_accounts_id' => 1, 'battlenet_id' => 1, 'battletag' => 'Test#1', 'blizz_id' => 1, 'region' => 1, 'patreon' => 0, 'private' => 0]));
        $filters += $player ? ['player' => self::player()] : ['timeframe_type' => 'minor', 'timeframe' => [self::NEWEST_GAME_VERSION], 'game_type' => ['sl']];

        return $this->postJson('/api/v2/dashboard/recipe', ['filters' => $filters] + Arr::only($recipe, ['steps', 'min_games', 'compare']))
            ->assertJsonPath('message', null)->assertOk()->assertJsonPath('status', 'success')->json('rows');
    }

    /** A player's older games can be on a map that's no longer played, and a card can pass it on */
    public function test_recipe_takes_a_retired_map(): void
    {
        $retired = DB::table('maps')->where('playable', 0)->where('name', 'Haunted Mines')->value('name');
        $this->assertNotNull($retired);
        $recipe = ['steps' => [['do' => 'group', 'by' => ['hero']], ['do' => 'work_out', 'columns' => ['win_rate']]], 'min_games' => 1];
        $this->assertIsArray($this->recipe($recipe, ['game_map' => [$retired]], true));
        $this->postJson('/api/v2/dashboard/recipe', ['filters' => ['player' => self::player(), 'game_map' => ['Nowhere']]] + $recipe)->assertStatus(422);
    }

    /** Group and work out, against the raw games */
    public function test_recipe_rows_match_the_games(): void
    {
        $own = ['hero' => 'hero', 'map' => 'map', 'role' => 'role', 'party_size' => fn ($game) => max(1, $game->stack_size), 'month' => fn ($game) => substr($game->game_date, 0, 7)];
        foreach ([[true, $own, $this->ownGames(), 1], [false, Arr::only($own, ['hero', 'map', 'role', 'party_size']), $this->everyonesGames(), 10]] as [$player, $groups, $games, $least]) {
            foreach ($groups as $group => $by) {
                $rows = $this->recipe(['steps' => [['do' => 'group', 'by' => [$group]], ['do' => 'work_out', 'columns' => ['win_rate']]], 'min_games' => $least], [], $player);
                $expected = $games->groupBy($by)->filter(fn ($games) => $games->count() >= $least);
                $this->assertNotEmpty($expected);
                $this->assertCount($expected->count(), $rows, ($player ? 'player' : 'everyone')." by $group");
                foreach ($rows as $row) {
                    $key = $group === 'month' ? substr($row['keys'][$group], 0, 7) : $row['keys'][$group];
                    $this->assertStat($expected[$key]->count(), $row['values']['games'], "Games by $group, $key");
                    $this->assertStat($this->stat($expected[$key], 'win_rate'), $row['values']['win_rate'], "Win rate by $group, $key");
                }
            }
        }
    }

    public function test_recipe_sorts_keeps_and_leaves_out_few_games(): void
    {
        $rows = $this->recipe(['steps' => [['do' => 'group', 'by' => ['hero']], ['do' => 'work_out', 'columns' => ['win_rate']], ['do' => 'sort', 'by' => 'win_rate', 'direction' => 'desc'], ['do' => 'keep', 'how' => 'top', 'count' => 5]], 'min_games' => 20], [], true);

        $expected = $this->ownGames()->groupBy('hero')->filter(fn ($games) => $games->count() >= 20)->map(fn ($games) => round($this->stat($games, 'win_rate'), 2))->sortDesc()->take(5);
        $this->assertSame(array_map('floatval', $expected->values()->all()), array_map(fn ($row) => (float) $row['values']['win_rate'], $rows));
        foreach ($rows as $row) {
            $this->assertGreaterThanOrEqual(20, $row['values']['games']);
        }
    }

    /** Your games beside everyone's, their difference, and with or without a friend */
    public function test_compared_recipes(): void
    {
        $steps = [['do' => 'group', 'by' => ['hero']], ['do' => 'work_out', 'columns' => ['win_rate']]];
        $everyone = $this->everyonesGames()->groupBy('hero');
        $rows = $this->recipe(['steps' => $steps, 'min_games' => 1, 'compare' => ['who' => 'everyone', 'filters' => []]], ['game_type' => ['sl']], true);
        $compared = 0;
        foreach ($rows as $row) {
            if (($row['values']['other_win_rate'] ?? null) !== null) {
                $other = $this->stat($everyone[$row['keys']['hero']], 'win_rate');
                $this->assertStat($other, $row['values']['other_win_rate'], "Everyone's {$row['keys']['hero']}");
                $this->assertEqualsWithDelta($row['values']['win_rate'] - $other, $row['values']['diff_win_rate'], 0.011);
                $compared++;
            }
        }
        $this->assertGreaterThan(0, $compared);

        $together = DB::table('player')->where('blizz_id', self::FRIEND['blizz_id'])->pluck('team', 'replayID');
        [$with, $without] = $this->ownGames()->partition(fn ($game) => ($together[$game->replayID] ?? null) === $game->team);
        $this->assertNotEmpty($with);
        $rows = $this->recipe(['steps' => [['do' => 'group', 'by' => ['role']], ['do' => 'work_out', 'columns' => ['win_rate']]], 'min_games' => 1, 'compare' => ['who' => 'same', 'filters' => []]], ['friend' => self::FRIEND], true);
        foreach ($rows as $row) {
            $role = $row['keys']['role'];
            $this->assertStat($with->where('role', $role)->count(), $row['values']['games'], "Games together, $role");
            $this->assertStat($this->stat($with->where('role', $role), 'win_rate'), $row['values']['win_rate'], "Together, $role");
            $this->assertStat($this->stat($without->where('role', $role), 'win_rate'), $row['values']['other_win_rate'], "Apart, $role");
        }
    }

    // Example boards

    public static function boards(): array
    {
        $keys = array_keys(require __DIR__.'/../../../config/site_dashboard.php');

        return array_combine($keys, array_map(fn ($key) => [$key], $keys));
    }

    #[DataProvider('boards')]
    public function test_example_board_opens_whole(string $key): void
    {
        $response = $this->get("/Dashboard/Examples?board=$key")->assertOk();
        $cards = collect($response->viewData('cards'));
        $this->assertSame($key, $response->viewData('board')['id']);
        $this->assertNotEmpty($cards);
        $ids = $cards->keyBy('id');

        foreach ($cards as $card) {
            $this->assertNotNull(config('dashboard.items.'.$card['card_type']) ?? config('dashboard.cards.'.$card['card_type']), "Card {$card['id']} is a {$card['card_type']}, which isn't a card");
        }
        foreach ($response->viewData('arrows') as $arrow) {
            foreach (['source', 'target'] as $end) {
                $this->assertArrayHasKey($arrow[$end]['card_id'], $ids, "Arrow {$arrow['id']} has no $end");
            }
        }
    }
}
