<?php

namespace Tests\Feature\Characterization;

use App\Models\Hero;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\FeatureTestCase;

/**
 * The public API and the site's own pages answer the same question the same way: the same filters,
 * several values included, give the same rows.
 */
class ApiSiteParityTest extends FeatureTestCase
{
    use SeedFixtures;

    private const ALL_GAME_TYPES = ['qm', 'ud', 'hl', 'tl', 'sl', 'ar'];

    // ApiAccountsSeeder's "basic" account, which is migrated and so gets live data
    private static function key(): string
    {
        return str_pad('basic_local_api_key_', 60, '0');
    }

    public static function matchFilters(): array
    {
        return [
            'one hero' => [['hero' => [self::PLAYER_HERO]], []],
            'several heroes' => [['hero' => [self::PLAYER_HERO, self::HERO]], []],
            'several roles' => [[], ['role' => ['Support', 'Tank']]],
            'heroes and a role' => [['hero' => [self::PLAYER_HERO, self::HERO]], ['role' => ['Healer']]],
        ];
    }

    /**
     * @param  array{hero?: list<string>}  $heroes  by name, as the API takes them
     * @param  array{role?: list<string>}  $roles
     */
    #[DataProvider('matchFilters')]
    public function test_player_matches_match_the_match_history_page(array $heroes, array $roles): void
    {
        $api = $this->get(route('api.external.players.matches', [], false).'?'.http_build_query(array_filter([
            'battletag' => self::PLAYER_BATTLETAG.'#194',
            'region' => 'NA',
            'hero' => isset($heroes['hero']) ? implode(',', $heroes['hero']) : null,
            'role' => isset($roles['role']) ? implode(',', $roles['role']) : null,
            'api_token' => self::key(),
        ])));

        // The page sends hero ids
        $heroIds = isset($heroes['hero']) ? Hero::whereIn('name', $heroes['hero'])->pluck('id')->sort()->values()->all() : null;
        $site = $this->postJson('/api/v2/player/match/history', [
            'battletag' => self::PLAYER_BATTLETAG,
            'blizz_id' => self::PLAYER_BLIZZ_ID,
            'region' => self::PLAYER_REGION,
            'game_type' => self::ALL_GAME_TYPES,
            'hero' => $heroIds,
            'role' => $roles['role'] ?? null,
            'season' => null,
            'pagination_page' => 1,
        ]);

        $api->assertOk();
        $site->assertOk();
        $this->assertNotEmpty($site->json('data'), 'The seeded player should have games for these filters');
        $this->assertSame($site->json('total'), $api->json('total'));
        $this->assertEquals($site->json('data'), $api->json('data'));
    }

    public function test_several_heroes_take_in_each_heros_games(): void
    {
        $matches = fn (string $hero) => $this->get(route('api.external.players.matches', [], false).'?'.http_build_query([
            'battletag' => self::PLAYER_BATTLETAG.'#194', 'region' => 'NA', 'hero' => $hero, 'api_token' => self::key(),
        ]))->json('total');

        $this->assertSame($matches(self::PLAYER_HERO) + $matches(self::HERO), $matches(self::PLAYER_HERO.','.self::HERO));
    }

    public function test_hero_stats_ban_phases_match_the_page_and_add_up_to_ban_rate(): void
    {
        $api = $this->get(route('api.external.heroes.stats', [], false).'?'.http_build_query([
            'timeframe_type' => 'minor', 'timeframe' => self::GAME_VERSION, 'game_type' => 'Storm League',
            'ban_phases' => 'true', 'api_token' => self::key(),
        ]));

        $site = $this->postJson('/api/v1/global/hero', [
            'timeframe_type' => 'minor',
            'timeframe' => [self::GAME_VERSION],
            'game_type' => ['sl'],
            'statfilter' => 'win_rate',
            'mirror' => 0,
            'ban_phases' => true,
        ]);

        $api->assertOk();
        $site->assertOk();
        $this->assertEquals($site->json('data'), $api->json('data'));

        $rows = collect($site->json('data'));
        $this->assertTrue($rows->contains(fn ($row) => $row['ban_rate'] > 0), 'The seeded patch should have bans');
        foreach ($rows as $row) {
            $this->assertEqualsWithDelta($row['ban_rate'], $row['early_ban_rate'] + $row['mid_ban_rate'], 0.011, $row['name'].': early and mid should add up to the ban rate');
        }
    }

    public function test_hero_stats_leave_out_ban_phases_unless_asked(): void
    {
        $site = $this->postJson('/api/v1/global/hero', [
            'timeframe_type' => 'minor', 'timeframe' => [self::GAME_VERSION], 'game_type' => ['sl'], 'statfilter' => 'win_rate', 'mirror' => 0,
        ]);

        $site->assertOk();
        $this->assertArrayNotHasKey('early_ban_rate', $site->json('data.0'));
        $this->assertArrayNotHasKey('average_early_ban_rate', $site->json());
    }
}
