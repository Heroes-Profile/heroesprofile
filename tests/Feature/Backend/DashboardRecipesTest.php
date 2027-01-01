<?php

namespace Tests\Feature\Backend;

use App\Models\BattlenetAccount;
use App\Support\AnalyticalDb;
use App\Support\GameLength;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Characterization\SeedFixtures;
use Tests\Feature\FeatureTestCase;

/**
 * Every recipe the site ships, on its cards, blueprints and example boards: each row's games, win rate and comparison
 * counted again from the games themselves, and its steps followed (sorted as it says, only what it keeps).
 */
class DashboardRecipesTest extends FeatureTestCase
{
    use SeedFixtures;

    /** With NEWEST_GAME_VERSION, the two patches with 1,500 full Storm League games between them, two thirds with Lúcio */
    private const PATCH_BEFORE = '2.57.1.98785';

    private const RECIPE_HERO = 'Lúcio';

    private const RECIPE_MAP = 'Infernal Shrines';

    private const FRIEND = ['battletag' => 'Synchro', 'blizz_id' => 6317051, 'region' => 1];

    private const LEVEL_COLUMNS = ['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty'];

    /** @var array<int, array<string, mixed>>|null every game row recipes can read, once a run */
    private static ?array $rows = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (self::$rows === null) {
            self::$rows = AnalyticalDb::rows('SELECT replay_id, team, blizz_id, region, game_type, game_map, game_version_id, season, hero, role, league_tier, hero_level_bucket,
                stack_size, team_stack_value, enemy_stack_value, player_match_quality, winner, is_complete, is_duplicate, has_banned, mirror, has_scores, has_talents, game_length,
                40 * player_conservative_rating - player_change AS mmr_before, '.implode(', ', self::LEVEL_COLUMNS).' FROM hp.games WHERE game_type != 0')
                ->map(fn ($row) => $row->toArray())->all();
        }
    }

    public static function recipes(): array
    {
        $config = require __DIR__.'/../../../config/dashboard.php';
        $recipes = [];
        foreach ($config['cards'] as $type => $card) {
            if ($card['kind'] === 'recipe') {
                $recipes[$type] = [$type, $card['default_filters'] ?? []];
            }
        }
        foreach ($config['blueprints'] as $name => $blueprint) {
            foreach ($blueprint['cards'] as $index => $entry) {
                if (isset($entry['filters']['recipe'])) {
                    $recipes["$name, card $index"] = [$entry['type'], $entry['filters'] + ($config['cards'][$entry['type']]['default_filters'] ?? [])];
                }
            }
        }

        return $recipes;
    }

    #[DataProvider('recipes')]
    public function test_shipped_recipe_says_what_the_games_do(string $type, array $filters): void
    {
        $this->actingAs((new BattlenetAccount)->forceFill(['battlenet_accounts_id' => 1, 'battlenet_id' => 1, 'battletag' => 'Test#1', 'blizz_id' => 1, 'region' => 1, 'patreon' => 0, 'private' => 0]));
        $card = config("dashboard.cards.$type");
        $player = in_array('player', $card['filters'], true);
        $asks = $this->asks($card, $filters, $player);
        $recipe = ['min_games' => config('recipes.min_games.'.($player ? 'player' : 'global').'.lowest')] + $filters['recipe'];

        $answer = $this->postJson('/api/v2/dashboard/recipe', ['filters' => $asks] + Arr::only($recipe, ['steps', 'min_games', 'compare']))
            ->assertJsonPath('message', null)->assertOk()->json();
        if (! $answer['rows']) {
            $this->assertNothingFits($asks, $recipe, $player);

            return;
        }

        $mine = $this->games($asks);
        $theirs = empty($recipe['compare']) ? null : $this->games($this->comparedWith($asks, $recipe['compare'], $player));
        $groups = $answer['groups'];
        $levels = in_array('each_level', array_column($recipe['steps'], 'do'), true);
        $all = $mine;
        $mine = $mine->groupBy(fn ($row) => $this->key($row, $groups));
        $theirs = $theirs?->groupBy(fn ($row) => $this->key($row, $groups));

        foreach ($answer['rows'] as $row) {
            $key = $this->shownKey($row['keys'], $groups);
            if ($levels) {
                // Put together a level at a time, as far as there are games: the games with every talent it got to
                $picked = array_filter(array_combine(self::LEVEL_COLUMNS, array_map('intval', explode('-', $key))));
                $mine[$key] = $all->filter(fn ($game) => array_intersect_key(array_map('intval', $game), $picked) == $picked);
            }
            $this->assertArrayHasKey($key, $mine->all(), "No game has $key");
            $what = ($filters['recipe']['name'] ?? $type).", $key";
            $this->assertNumbers($mine[$key], $row['values'], '', $what);
            if (isset($row['values']['evenness'])) {
                $this->assertEqualsWithDelta(100 * $mine[$key]->whereNotNull('player_match_quality')->avg('player_match_quality'), $row['values']['evenness'], 0.0051, "$what: evenness");
            }
            if (isset($row['values']['distinct_games'])) {
                $this->assertSame($mine[$key]->unique('replay_id')->count(), (int) $row['values']['distinct_games'], "$what: distinct games");
            }
            if (isset($row['values']['share_first'])) {
                $first = explode(' / ', $key)[0];
                $all = $mine->filter(fn ($games, $other) => explode(' / ', $other)[0] === $first && ! in_array('', explode(' / ', $other), true))->sum(fn ($games) => $games->count());
                $this->assertEqualsWithDelta(100 * $mine[$key]->count() / $all, $row['values']['share_first'], 0.0051, "$what: share");
            }
            if ($theirs) {
                $other = $theirs[$key] ?? collect();
                if (($row['values']['other_games'] ?? null) !== null) {
                    $this->assertNumbers($other, $row['values'], 'other_', "$what, compared");
                }
                if (isset($row['values']['diff_win_rate'])) {
                    $this->assertEqualsWithDelta($mine[$key]->avg('winner') * 100 - $other->avg('winner') * 100, $row['values']['diff_win_rate'], 0.011, "$what, difference");
                }
            }
        }
        $this->assertStepsFollowed($recipe, $answer['rows'], $mine);
    }

    /** What its card asks with: the picks its arrows would pass, then its own */
    private function asks(array $card, array $filters, bool $player): array
    {
        $arrow = $filters['arrow'] ?? [];
        $needs = fn ($key) => in_array($key, $arrow, true) || (in_array($key, $card['filters'], true) && ! in_array($key, $card['optional'] ?? [], true));
        $timeframe = $filters['timeframe'] ?? null;

        return array_filter([
            'player' => $player ? ['battletag' => self::PLAYER_BATTLETAG, 'blizz_id' => self::PLAYER_BLIZZ_ID, 'region' => self::PLAYER_REGION] : null,
            'friend' => in_array('friend', $arrow, true) ? self::FRIEND : null,
            'hero' => $needs('hero') ? self::RECIPE_HERO : null,
            'game_map' => $needs('game_map') ? [$player ? $this->ownMap($needs('hero'), in_array('friend', $arrow, true)) : self::RECIPE_MAP] : null,
            'timeframe_type' => $player ? null : 'minor',
            'timeframe' => $player ? null : (is_string($timeframe) && str_starts_with($timeframe, '@recent') ? [self::NEWEST_GAME_VERSION, self::PATCH_BEFORE] : [self::NEWEST_GAME_VERSION]),
            'game_type' => $player ? null : ['sl'],
        ]) + Arr::except($filters, ['recipe', 'arrow', 'nth', 'timeframe', 'timeframe_type', 'season']);
    }

    /** The map the player has most games on, on the hero and with the friend it's asked for */
    private function ownMap(bool $hero, bool $friend): string
    {
        $games = $this->games(array_filter(['player' => ['blizz_id' => self::PLAYER_BLIZZ_ID], 'hero' => $hero ? self::RECIPE_HERO : null, 'friend' => $friend ? self::FRIEND : null]));

        return DB::table('maps')->where('map_id', $games->countBy('game_map')->sortDesc()->keys()->first())->value('name');
    }

    /** An empty answer is right when no row has the games it needs, or none of those that do is one its steps keep */
    private function assertNothingFits(array $asks, array $recipe, bool $player): void
    {
        $steps = $recipe['steps'];
        $groups = $steps[0]['by'];
        $enough = fn ($filters, $least) => $this->games($filters)->countBy(fn ($row) => $this->key($row, $groups))->filter(fn ($count) => $count >= $least)->keys();
        $rows = $enough($asks, $recipe['min_games']);
        $keeps = array_filter($steps, fn ($step) => $step['do'] === 'keep' && in_array($step['how'], ['at_least', 'at_most'], true));
        if (! $keeps) {
            $this->assertEmpty($rows->all(), 'No rows, though these have enough games');

            return;
        }
        // The same without what it keeps: every row left out is short of it
        $all = $this->postJson('/api/v2/dashboard/recipe', ['filters' => $asks, 'steps' => array_values(array_diff_key($steps, $keeps))] + Arr::only($recipe, ['min_games', 'compare']))->assertOk()->json('rows');
        $this->assertNotEmpty($all);
        foreach ($all as $row) {
            $this->assertNotEmpty(array_filter($keeps, fn ($keep) => ($value = $row['values'][$keep['column']] ?? null) === null
                || ($keep['how'] === 'at_least' ? $value < $keep['value'] : $value > $keep['value'])), 'Left out: '.json_encode($row));
        }
    }

    /** The comparison's games, read from its settings */
    private function comparedWith(array $asks, array $compare, bool $player): array
    {
        $own = $compare['filters'] ?? [];
        if ($compare['who'] === 'same') {
            return Arr::except($asks, 'friend') + ['without' => $asks['friend'] ?? null];
        }
        $set = $own + Arr::except($asks, ['player', 'friend']) + ($player ? ['timeframe' => [self::NEWEST_GAME_VERSION]] : []);
        if (! empty($own['previous_patch'])) {
            $set['timeframe'] = [self::PATCH_BEFORE];
        }

        return $set;
    }

    private function games(array $filters): Collection
    {
        static $lookups = null;
        $lookups ??= [
            'heroes' => DB::table('heroes')->pluck('id', 'name'), 'maps' => DB::table('maps')->pluck('map_id', 'name'),
            'patches' => DB::table('season_game_versions')->pluck('id', 'game_version'), 'types' => ['qm' => 1, 'ud' => 2, 'hl' => 3, 'tl' => 4, 'sl' => 5, 'ar' => 6],
        ];
        $heroes = array_map(fn ($hero) => $lookups['heroes'][$hero], (array) ($filters['hero'] ?? []));
        $maps = array_map(fn ($map) => $lookups['maps'][$map], (array) ($filters['game_map'] ?? []));
        $types = array_map(fn ($type) => $lookups['types'][$type], (array) ($filters['game_type'] ?? []));
        $patches = array_map(fn ($patch) => $lookups['patches'][$patch], $filters['timeframe'] ?? []);
        $ranks = array_map('intval', (array) ($filters['league_tier'] ?? []));
        $friend = $filters['friend'] ?? $filters['without'] ?? null;
        $together = $friend ? collect(self::$rows)->where('blizz_id', $friend['blizz_id'])->keyBy(fn ($row) => $row['replay_id'].'|'.$row['team'])->all() : [];

        return collect(array_filter(self::$rows, fn ($row) => ! $row['is_duplicate']
            && (! $heroes || in_array((int) $row['hero'], $heroes, true))
            && (! $maps || in_array((int) $row['game_map'], $maps, true))
            && (! $types || in_array((int) $row['game_type'], $types, true))
            && (! $ranks || in_array((int) $row['league_tier'], $ranks, true))
            && (empty($filters['role']) || in_array($row['role'], (array) $filters['role'], true))
            && (isset($filters['player'])
                ? (int) $row['blizz_id'] === $filters['player']['blizz_id'] && $row['has_scores'] && $row['has_talents']
                    && (! $friend || isset($together[$row['replay_id'].'|'.$row['team']]) === isset($filters['friend']))
                : in_array((int) $row['game_version_id'], $patches, true) && $row['is_complete'] && ! $row['has_banned'] && ! $row['mirror'])));
    }

    /** The row a game is in: only what these recipes group by. An unknown one fails, to be added here */
    private function key(array $row, array $groups): string
    {
        return implode(' / ', array_map(fn ($group) => (string) match (true) {
            $group === 'hero' => $row['hero'],
            $group === 'map' => $row['game_map'],
            $group === 'role' => $row['role'],
            $group === 'patch' => $row['game_version_id'],
            $group === 'season' => $row['season'],
            $group === 'rank' => $row['league_tier'],
            $group === 'hero_level' => $row['hero_level_bucket'],
            $group === 'game_length' => max(array_filter([0, 12, 16, 20, 25], fn ($minute) => $minute * 60 <= GameLength::played((int) $row['game_length'], (int) $row['game_type']))),
            $group === 'game' => (int) $row['replay_id'],
            $group === 'game_type' => (int) $row['game_type'],
            $group === 'party_size' => max(1, (int) $row['stack_size']),
            $group === 'team_setup' => (int) $row['team_stack_value'],
            $group === 'enemy_setup' => (int) $row['enemy_stack_value'],
            $group === 'setup_matchup' => max((int) $row['team_stack_value'], (int) $row['enemy_stack_value']) * 100000 + min((int) $row['team_stack_value'], (int) $row['enemy_stack_value']),
            $group === 'team_mmr_gap' => $this->mmrGap($row),
            // The biggest party's digit is the first that isn't 0, fives first
            $group === 'enemy_party' => 5 - strspn($row['enemy_stack_value'], '0'),
            $group === 'evenness' => $row['player_match_quality'] === null ? '' : ($row['player_match_quality'] < 0.5 ? 1 : ($row['player_match_quality'] < 0.7 ? 2 : 3)),
            $group === 'build' => implode('-', array_map(fn ($level) => (int) $row[$level], self::LEVEL_COLUMNS)),
            str_starts_with($group, 'talent_') => (int) $row[self::LEVEL_COLUMNS[array_search((int) substr($group, 7), [1, 4, 7, 10, 13, 16, 20], true)]],
        }, $groups));
    }

    /** The team's average MMR before the game less the other team's, as its band; '' without everyone's */
    private function mmrGap(array $row): int|string
    {
        static $games = null;
        $games ??= collect(self::$rows)->where('mmr_before', '!==', null)->groupBy('replay_id');
        $players = $games[$row['replay_id']] ?? collect();
        if ($players->count() !== 10) {
            return '';
        }
        [$own, $other] = $players->partition(fn ($player) => (int) $player['team'] === (int) $row['team']);
        $gap = $own->avg('mmr_before') - $other->avg('mmr_before');

        return match (true) {
            $gap < -300 => 1,
            $gap < -100 => 2,
            $gap <= 100 => 3,
            $gap <= 300 => 4,
            default => 5,
        };
    }

    /** The same for a row of the answer, by the names it shows */
    private function shownKey(array $keys, array $groups): string
    {
        static $ids = null;
        $ids ??= ['hero' => DB::table('heroes')->pluck('id', 'name'), 'map' => DB::table('maps')->pluck('map_id', 'name'), 'patch' => DB::table('season_game_versions')->pluck('id', 'game_version'), 'game_type' => DB::table('game_types')->pluck('type_id', 'name'),
            'rank' => array_flip(['Unranked', 'Bronze', 'Silver', 'Gold', 'Platinum', 'Diamond', 'Master']),
            'hero_level' => ['1-5' => 1, '5-10' => 5, '10-15' => 10, '15-25' => 15, '25-40' => 25, '40-60' => 40, '60-80' => 60, '80-100' => 80, '100+' => 100]];

        return implode(' / ', array_map(fn ($group) => (string) match (true) {
            isset($ids[$group]) => $ids[$group][$keys[$group]],
            // When its MMR was worked out, when it was played, then its id
            $group === 'game' => (int) substr($keys['game'], 40),
            $group === 'build' => implode('-', array_map(fn ($level) => (int) ($keys['build'][$level]['talent_id'] ?? 0), self::LEVEL_COLUMNS)),
            str_starts_with($group, 'talent_') => $keys[$group]['talent_id'],
            default => $keys[$group],
        }, $groups));
    }

    private function assertNumbers(Collection $games, array $values, string $side, string $what): void
    {
        $this->assertSame($games->count(), $values[$side.'games'], "$what: games");
        $rate = 100 * $games->sum('winner') / $games->count();
        $margin = 196 * sqrt($rate / 100 * (1 - $rate / 100) / $games->count());
        foreach (['win_rate' => $rate, 'confidence' => $margin, 'win_rate_low' => $rate - $margin] as $column => $expected) {
            if (isset($values[$side.$column])) {
                $this->assertEqualsWithDelta($expected, $values[$side.$column], 0.0051, "$what: $column");
            }
        }
    }

    private function assertStepsFollowed(array $recipe, array $rows, Collection $mine): void
    {
        $steps = $recipe['steps'];
        foreach ($rows as $row) {
            $this->assertGreaterThanOrEqual($recipe['min_games'], $row['values']['games']);
        }
        $sorts = array_keys(array_column($steps, 'do'), 'sort');
        foreach ($steps as $index => $step) {
            if ($step['do'] === 'keep' && $step['how'] === 'top') {
                $this->assertLessThanOrEqual($step['count'], count($rows));
            } elseif ($step['do'] === 'keep' && in_array($step['how'], ['at_least', 'at_most'], true) && isset($rows[0]['values'][$step['column']])) {
                foreach ($rows as $row) {
                    $this->{$step['how'] === 'at_least' ? 'assertGreaterThanOrEqual' : 'assertLessThanOrEqual'}($step['value'], round($row['values'][$step['column']], 2));
                }
            } elseif ($index === end($sorts) && array_key_exists($step['by'], $rows[0]['values'])) {
                $shown = array_values(array_filter(array_map(fn ($row) => $row['values'][$step['by']], $rows), fn ($value) => $value !== null));
                $sorted = $shown;
                $step['direction'] === 'asc' ? sort($sorted) : rsort($sorted);
                $this->assertSame($sorted, $shown, "Sorted by {$step['by']}");
            }
        }

        // Group, then sort and keep the top alone: the best of all of them, not just some in order
        if (array_column($steps, 'do') === ['group', 'work_out', 'sort', 'keep'] && $steps[2]['by'] === 'win_rate' && $steps[3]['how'] === 'top') {
            $rates = $mine->filter(fn ($games) => $games->count() >= $recipe['min_games'])->map(fn ($games) => round(100 * $games->avg('winner'), 2))->values()->all();
            $steps[2]['direction'] === 'asc' ? sort($rates) : rsort($rates);
            $this->assertEquals(array_slice($rates, 0, $steps[3]['count']), array_map(fn ($row) => $row['values']['win_rate'], $rows));
        }
    }
}
