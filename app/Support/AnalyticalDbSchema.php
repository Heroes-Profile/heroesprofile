<?php

namespace App\Support;

use App\Http\Controllers\Global\GlobalDraftController;

/**
 * analyticaldb's tables. Laravel migrations can't target ClickHouse, so this is the schema's source for new databases
 * (php artisan analyticaldb:schema). Change it together with the production table.
 *
 * hp.games holds every game MySQL has, one row per player, with MySQL's NULLs. is_complete marks the games the
 * globals count (10 players, 5 a side, a scores and a talents row for each); has_scores and has_talents say whether
 * that player's MySQL row exists, for pages that joined one of those tables. bans keep their team and order with
 * empty bans as hero 0; draft_order keeps player_slot (the drafter's slot for a pick, the team for a ban).
 * player_order is the game's players in MySQL insert (player_table_id) order, 0-9, the order MySQL returns them in.
 */
class AnalyticalDbSchema
{
    public const DATABASE = 'hp';

    /** One row per player per game */
    public const GAMES = <<<'SQL'
        CREATE TABLE IF NOT EXISTS hp.games
        (
            replay_id UInt32,
            game_date DateTime,
            date_added DateTime,
            game_type UInt8,
            game_map UInt8,
            game_version_id UInt16,
            season UInt16,
            region UInt8,
            game_length UInt16,
            mmr_status Nullable(Int8),
            is_duplicate UInt8,
            has_banned UInt8 DEFAULT 0,
            is_complete UInt8,
            player_match_quality Nullable(Float64),
            hero_match_quality Nullable(Float64),
            role_match_quality Nullable(Float64),
            map_match_quality Nullable(Float64),
            bans Array(Tuple(team UInt8, hero UInt8)),
            draft_order Array(Tuple(pick_number UInt8, type UInt8, player_slot Nullable(UInt8), hero UInt8)),
            first_pick_team Nullable(UInt8),
            blizz_id UInt32,
            battletag Int32,
            hero UInt8,
            role LowCardinality(String),
            hero_level UInt8,
            hero_level_bucket UInt8,
            mastery_taunt Nullable(UInt8),
            team UInt8,
            player_order UInt8,
            winner UInt8,
            party Nullable(Int32),
            stack_size Nullable(UInt8),
            team_stack_value LowCardinality(String),
            enemy_stack_value LowCardinality(String),
            mirror UInt8,
            league_tier UInt8,
            hero_league_tier UInt8,
            role_league_tier UInt8,
            map_league_tier UInt8 DEFAULT 0,
            player_conservative_rating Nullable(Float64),
            player_mean Nullable(Float64),
            player_standard_deviation Nullable(Float64),
            player_change Nullable(Float64),
            hero_conservative_rating Nullable(Float64),
            hero_mean Nullable(Float64),
            hero_standard_deviation Nullable(Float64),
            hero_change Nullable(Float64),
            role_conservative_rating Nullable(Float64),
            role_mean Nullable(Float64),
            role_standard_deviation Nullable(Float64),
            role_change Nullable(Float64),
            map_conservative_rating Nullable(Float64),
            map_mean Nullable(Float64),
            map_standard_deviation Nullable(Float64),
            map_change Nullable(Float64),
            mmr_date_parsed Nullable(DateTime),
            allies Array(UInt8),
            ally_roles Array(LowCardinality(String)),
            enemies Array(UInt8),
            has_talents UInt8,
            level_one Nullable(UInt16),
            level_four Nullable(UInt16),
            level_seven Nullable(UInt16),
            level_ten Nullable(UInt16),
            level_thirteen Nullable(UInt16),
            level_sixteen Nullable(UInt16),
            level_twenty Nullable(UInt16),
            -- Seconds each talent was picked, level_one ... level_twenty order; empty when unknown (games before deep extracts)
            talent_times Array(UInt16),
            has_scores UInt8,
            level Nullable(UInt8),
            kills Nullable(UInt16),
            assists Nullable(UInt16),
            takedowns Nullable(UInt16),
            deaths Nullable(UInt16),
            highest_kill_streak Nullable(UInt16),
            hero_damage Nullable(UInt32),
            siege_damage Nullable(UInt32),
            structure_damage Nullable(UInt32),
            minion_damage Nullable(UInt32),
            creep_damage Nullable(UInt32),
            summon_damage Nullable(UInt32),
            time_cc_enemy_heroes Nullable(UInt32),
            healing Nullable(UInt32),
            self_healing Nullable(UInt32),
            damage_taken Nullable(UInt32),
            experience_contribution Nullable(UInt32),
            town_kills Nullable(UInt16),
            time_spent_dead Nullable(UInt16),
            merc_camp_captures Nullable(UInt16),
            watch_tower_captures Nullable(UInt16),
            meta_experience Nullable(UInt32),
            match_award LowCardinality(Nullable(String)),
            protection_allies Nullable(UInt32),
            silencing_enemies Nullable(UInt16),
            rooting_enemies Nullable(UInt16),
            stunning_enemies Nullable(UInt16),
            clutch_heals Nullable(UInt16),
            escapes Nullable(UInt16),
            vengeance Nullable(UInt16),
            outnumbered_deaths Nullable(UInt16),
            teamfight_escapes Nullable(UInt16),
            teamfight_healing Nullable(UInt32),
            teamfight_damage_taken Nullable(UInt32),
            teamfight_hero_damage Nullable(UInt32),
            multikill Nullable(UInt16),
            physical_damage Nullable(UInt32),
            spell_damage Nullable(UInt32),
            regen_globes Nullable(UInt16),
            first_to_ten Nullable(UInt8),
            time_on_fire Nullable(UInt16),
            PROJECTION by_player
            (
                SELECT * ORDER BY blizz_id, region, game_date
            ),
            PROJECTION by_replay
            (
                SELECT replay_id, team, player_order, blizz_id, region, battletag, hero, winner, party, hero_level, mastery_taunt,
                    player_conservative_rating, game_type, game_version_id, game_map, game_date, date_added, is_duplicate, stack_size
                ORDER BY replay_id
            )
        )
        ENGINE = MergeTree
        ORDER BY (game_type, game_version_id, hero, game_map, replay_id)
        SQL;

    /**
     * Each team's XP over the game, one row per team (MySQL replay_experience_breakdown_blob). The blob's TimeSpan is
     * a date whose time of day is the game time; t keeps it as seconds. TotalXP isn't kept: it's the sum of the rest.
     */
    public const EXPERIENCE = <<<'SQL'
        CREATE TABLE IF NOT EXISTS hp.experience
        (
            replay_id UInt32,
            team UInt8,
            t Array(UInt16) CODEC(Delta, ZSTD(3)),
            team_level Array(UInt8) CODEC(Delta, ZSTD(3)),
            minion_xp Array(UInt32) CODEC(Delta, ZSTD(3)),
            creep_xp Array(UInt32) CODEC(Delta, ZSTD(3)),
            structure_xp Array(UInt32) CODEC(Delta, ZSTD(3)),
            hero_xp Array(UInt32) CODEC(Delta, ZSTD(3)),
            trickle_xp Array(UInt32) CODEC(Delta, ZSTD(3))
        )
        ENGINE = MergeTree
        ORDER BY (replay_id, team)
        SQL;

    /**
     * MySQL heroesprofile.battletags_real_ranks on the database VM, the ranked periods only, re-read every few minutes so
     * a rank the uploader sends after its game counts soon after. tier is 7 for Grandmaster. Through mysql_lookups
     * (hp_lookups: SELECT on the lookup tables only), so the VM only; the test container gets REAL_RANKS_TABLE.
     */
    public const REAL_RANKS_DICTIONARY = <<<'SQL'
        CREATE DICTIONARY IF NOT EXISTS hp.real_ranks
        (
            id UInt64, blizz_id UInt64, region UInt8, tier UInt8,
            first_replay_id UInt32, first_game_date DateTime, last_replay_id UInt32, last_game_date DateTime
        )
        PRIMARY KEY id
        SOURCE(MYSQL(NAME mysql_lookups QUERY 'SELECT id, blizz_id, region, IF(grandmaster = 1, 7, league_tier) AS tier, first_replayID AS first_replay_id, first_game_date, last_replayID AS last_replay_id, last_game_date FROM battletags_real_ranks WHERE unranked = 0 AND league_tier IS NOT NULL'))
        LIFETIME(MIN 240 MAX 300)
        LAYOUT(HASHED())
        SQL;

    public const REAL_RANKS_TABLE = <<<'SQL'
        CREATE TABLE IF NOT EXISTS hp.real_ranks
        (
            id UInt64, blizz_id UInt64, region UInt8, tier UInt8,
            first_replay_id UInt32, first_game_date DateTime, last_replay_id UInt32, last_game_date DateTime
        )
        ENGINE = MergeTree ORDER BY id
        SQL;

    /** The score columns hero_patch_stats sums, NULL counted as 0 (GlobalHeroOverviewController averages them per game) */
    public const HERO_PATCH_STATS = [
        'assists', 'clutch_heals', 'creep_damage', 'damage_taken', 'deaths', 'escapes', 'experience_contribution',
        'first_to_ten', 'healing', 'hero_damage', 'highest_kill_streak', 'kills', 'merc_camp_captures', 'minion_damage',
        'multikill', 'outnumbered_deaths', 'physical_damage', 'protection_allies', 'regen_globes', 'rooting_enemies',
        'self_healing', 'siege_damage', 'silencing_enemies', 'spell_damage', 'structure_damage', 'stunning_enemies',
        'summon_damage', 'takedowns', 'teamfight_damage_taken', 'teamfight_escapes', 'teamfight_healing',
        'teamfight_hero_damage', 'time_cc_enemy_heroes', 'time_on_fire', 'time_spent_dead', 'town_kills', 'vengeance',
        'watch_tower_captures',
    ];

    /** The games the Hero Overview counts, as the other global pages (AnalyticalDbGlobalFilters) */
    private const HERO_PATCH_WHERE = 'game_type != 0 AND is_complete = 1 AND has_banned = 0 AND is_duplicate = 0';

    private const HERO_PATCH_LEVELS = ['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty'];

    /**
     * The Hero Overview's per-patch counts: SummingMergeTree tables filled by materialized views on every insert into
     * hp.games (backfilled once by INSERT ... SELECT of the same queries). Rows sharing a key may not be summed yet,
     * so reads always sum() with GROUP BY. A game changed after its insert (has_banned, is_duplicate) stays counted.
     * Per player: mirror heroes skipped. Per game: the player_order 0 row. first_to_ten_games counts the games where
     * first_to_ten was tracked, its divisor.
     *
     * @return array<string, array{table: string, views: array<string, string>}> table name => CREATE TABLE and its views' SELECTs
     */
    public static function heroPatch(): array
    {
        $where = self::HERO_PATCH_WHERE;
        $key = 'hero UInt8, game_version_id UInt16, game_type UInt8, region UInt8';
        $keyColumns = 'hero, game_version_id, game_type, region';
        $counts = 'games UInt64, wins UInt64';
        $statSums = implode(', ', array_map(fn ($c) => "sum(ifNull($c, 0)) AS $c", self::HERO_PATCH_STATS));
        $statColumns = implode(', ', array_map(fn ($c) => "$c UInt64", self::HERO_PATCH_STATS));
        $statZeros = implode(', ', array_map(fn ($c) => "toUInt64(0) AS $c", self::HERO_PATCH_STATS));
        $levels = implode(', ', self::HERO_PATCH_LEVELS);
        $levelColumns = implode(', ', array_map(fn ($c) => "$c UInt16", self::HERO_PATCH_LEVELS));
        $levelValues = implode(', ', array_map(fn ($c) => "ifNull($c, 0) AS $c", self::HERO_PATCH_LEVELS));
        $slots = implode(', ', GlobalDraftController::FIRST_PICK_TEAM_SLOTS);

        $table = fn (string $name, string $columns, string $order) => "CREATE TABLE IF NOT EXISTS hp.$name ($columns)
            ENGINE = SummingMergeTree ORDER BY ($order)";

        return [
            'hero_patch_stats' => [
                'table' => $table('hero_patch_stats', "$key, games UInt64, wins UInt64, bans UInt64, game_time UInt64, first_to_ten_games UInt64, $statColumns", $keyColumns),
                'views' => [
                    'hero_patch_stats_mv' => "SELECT $keyColumns, count() AS games, sum(winner) AS wins, toUInt64(0) AS bans,
                        sum(game_length) AS game_time, countIf(first_to_ten IS NOT NULL) AS first_to_ten_games, $statSums
                        FROM hp.games WHERE $where AND mirror = 0 GROUP BY $keyColumns",
                    // Bans are per game, so from one row of it
                    'hero_patch_bans_mv' => "SELECT ban.hero AS hero, game_version_id, game_type, region, toUInt64(0) AS games, toUInt64(0) AS wins,
                        count() AS bans, toUInt64(0) AS game_time, toUInt64(0) AS first_to_ten_games, $statZeros
                        FROM hp.games ARRAY JOIN bans AS ban WHERE $where AND player_order = 0 AND ban.hero != 0
                        GROUP BY ban.hero, game_version_id, game_type, region",
                ],
            ],
            // Old replays have no bans or draft stored: ban and draft rates divide by the games that have them
            'hero_patch_totals' => [
                'table' => $table('hero_patch_totals', 'game_version_id UInt16, game_type UInt8, region UInt8, replays UInt64, replays_with_bans UInt64, replays_with_draft UInt64',
                    'game_version_id, game_type, region'),
                'views' => [
                    'hero_patch_totals_mv' => "SELECT game_version_id, game_type, region, count() AS replays, countIf(length(bans) > 0) AS replays_with_bans,
                        countIf(length(draft_order) = 16 AND first_pick_team IS NOT NULL) AS replays_with_draft
                        FROM hp.games WHERE $where AND player_order = 0 GROUP BY game_version_id, game_type, region",
                ],
            ],
            // Each slot of a full draft, won when the team that made it won
            'hero_patch_draft_order' => [
                'table' => $table('hero_patch_draft_order', "$key, pick_number UInt8, $counts", "$keyColumns, pick_number"),
                'views' => [
                    'hero_patch_draft_order_mv' => "SELECT d.hero AS hero, game_version_id, game_type, region, d.pick_number AS pick_number, count() AS games,
                        sum(if(if(d.pick_number IN ($slots), assumeNotNull(first_pick_team), 1 - assumeNotNull(first_pick_team)) = team, winner, 1 - winner)) AS wins
                        FROM hp.games ARRAY JOIN draft_order AS d
                        WHERE $where AND player_order = 0 AND length(draft_order) = 16 AND first_pick_team IS NOT NULL AND d.hero != 0
                        GROUP BY d.hero, game_version_id, game_type, region, d.pick_number",
                ],
            ],
            // stack_size 0 is a solo player: party size 1
            'hero_patch_party' => [
                'table' => $table('hero_patch_party', "$key, party_size UInt8, $counts", "$keyColumns, party_size"),
                'views' => [
                    'hero_patch_party_mv' => "SELECT $keyColumns, if(stack_size = 0, 1, assumeNotNull(stack_size)) AS party_size, count() AS games, sum(winner) AS wins
                        FROM hp.games WHERE $where AND mirror = 0 AND stack_size IS NOT NULL GROUP BY $keyColumns, party_size",
                ],
            ],
            // An unpicked level is 0
            'hero_patch_builds' => [
                'table' => $table('hero_patch_builds', "$key, $levelColumns, $counts", "$keyColumns, $levels"),
                'views' => [
                    'hero_patch_builds_mv' => "SELECT $keyColumns, $levelValues, count() AS games, sum(winner) AS wins
                        FROM hp.games WHERE $where AND mirror = 0 GROUP BY $keyColumns, $levels",
                ],
            ],
            'hero_patch_maps' => [
                'table' => $table('hero_patch_maps', "$key, game_map UInt8, $counts", "$keyColumns, game_map"),
                'views' => [
                    'hero_patch_maps_mv' => "SELECT $keyColumns, game_map, count() AS games, sum(winner) AS wins
                        FROM hp.games WHERE $where AND mirror = 0 GROUP BY $keyColumns, game_map",
                ],
            ],
            // Every other hero in the game: with this one (ally 1) or against it (ally 0)
            'hero_patch_matchups' => [
                'table' => $table('hero_patch_matchups', "$key, other_hero UInt8, ally UInt8, $counts", "$keyColumns, other_hero, ally"),
                'views' => [
                    'hero_patch_matchups_mv' => "SELECT $keyColumns, o.1 AS other_hero, o.2 AS ally, count() AS games, sum(winner) AS wins
                        FROM hp.games ARRAY JOIN arrayConcat(arrayMap(h -> (h, toUInt8(1)), allies), arrayMap(h -> (h, toUInt8(0)), enemies)) AS o
                        WHERE $where AND mirror = 0 GROUP BY $keyColumns, other_hero, ally",
                ],
            ],
            // The global pages' bans and draft by map (Hero Stats, Hero Maps, Draft, Drafter), read in place of
            // hp.games when no filter is on a player's own rank or hero level
            'global_bans' => [
                'table' => $table('global_bans', 'game_version_id UInt16, game_type UInt8, region UInt8, game_map UInt8, hero UInt8, bans UInt64',
                    'game_version_id, game_type, region, game_map, hero'),
                'views' => [
                    'global_bans_mv' => "SELECT game_version_id, game_type, region, game_map, ban.hero AS hero, count() AS bans
                        FROM hp.games ARRAY JOIN bans AS ban WHERE $where AND player_order = 0 AND ban.hero != 0
                        GROUP BY game_version_id, game_type, region, game_map, ban.hero",
                ],
            ],
            // Each slot of a full draft, won when the team that made it won; no first pick team counts as team 0, as the Draft page always has
            'global_draft' => [
                'table' => $table('global_draft', 'game_version_id UInt16, game_type UInt8, region UInt8, game_map UInt8, pick_number UInt8, hero UInt8, games UInt64, wins UInt64',
                    'game_version_id, game_type, region, game_map, pick_number, hero'),
                'views' => [
                    'global_draft_mv' => "SELECT game_version_id, game_type, region, game_map, d.pick_number AS pick_number, d.hero AS hero, count() AS games,
                        sum(if(if(d.pick_number IN ($slots), ifNull(first_pick_team, 0), 1 - ifNull(first_pick_team, 0)) = team, winner, 1 - winner)) AS wins
                        FROM hp.games ARRAY JOIN draft_order AS d
                        WHERE $where AND player_order = 0 AND length(draft_order) = 16 AND d.hero != 0
                        GROUP BY game_version_id, game_type, region, game_map, d.pick_number, d.hero",
                ],
            ],
        ];
    }

    /** A heroPatch() view's SELECT, runnable on its own for a backfill. Sums named after their column read the column. */
    public static function heroPatchSelect(string $select): string
    {
        return $select.' SETTINGS prefer_column_name_to_alias = 1';
    }

    /**
     * The backfill: each view's SELECT inserted into its table, for games up to $upTo (all when null)
     *
     * @return list<string>
     */
    public static function heroPatchBackfill(?int $upTo = null): array
    {
        $statements = [];
        foreach (self::heroPatch() as $table => $parts) {
            foreach ($parts['views'] as $select) {
                if ($upTo !== null) {
                    $select = preg_replace('/\bWHERE /', 'WHERE replay_id <= '.$upTo.' AND ', $select, 1);
                }
                $statements[] = "INSERT INTO hp.$table ".self::heroPatchSelect($select);
            }
        }

        return $statements;
    }

    /**
     * CREATE MATERIALIZED VIEW for one of heroPatch()'s views, feeding its table. It runs as its creator: the backend's
     * ingest user may only insert into hp.games, and a view failing on its insert fails the insert.
     */
    public static function heroPatchView(string $view, string $table, string $select): string
    {
        return "CREATE MATERIALIZED VIEW IF NOT EXISTS hp.$view TO hp.$table DEFINER = CURRENT_USER SQL SECURITY DEFINER AS ".self::heroPatchSelect($select);
    }
}
