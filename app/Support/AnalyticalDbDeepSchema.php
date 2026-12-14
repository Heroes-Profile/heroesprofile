<?php

namespace App\Support;

/**
 * Deep analytics in analyticaldb (database hp_deep): what the replay parser's deep extract records about each game,
 * one table per kind of event, written by the backend after the game's hp.games rows. Columns follow the BigQuery
 * tables (HeroesProfileDeepAnalytics DocRows) with tight types; the tables that only repeated hp.games (match,
 * player_match, player_scores, talent_picks, xp_breakdown) aren't here: read hp.games and hp.experience.
 *
 * Every table starts with the game's replay_id, game_date, game_type, game_map and region and is sorted by replay_id:
 * player pages find their replay_ids through hp.games' by_player, then read these by replay_id. A game extracted
 * again has its rows deleted from each table and written anew; hp_deep.games is written last, as the marker that a
 * game's rows are complete. Times are seconds into the game; x/y are map cells (0-255).
 */
class AnalyticalDbDeepSchema
{
    public const DATABASE = 'hp_deep';

    private const GAME = 'replay_id UInt32, game_date DateTime, game_type UInt8, game_map UInt8, region UInt8';

    // Point arrays: deltas of times and cells compress to a few bits each
    private const POINTS = 'Array(UInt16) CODEC(Delta, ZSTD(3))';

    private const CELLS = 'Array(UInt8) CODEC(Delta, ZSTD(3))';

    /** @return array<string, string> table => CREATE TABLE */
    public static function tables(): array
    {
        $game = self::GAME;
        $points = self::POINTS;
        $cells = self::CELLS;
        $table = fn (string $name, string $columns, string $order = 'replay_id, blizz_id', string $engine = 'MergeTree') => "CREATE TABLE IF NOT EXISTS hp_deep.$name ($columns) ENGINE = $engine ORDER BY ($order)";

        return [
            // One row per extracted game, written last: the games whose deep rows are complete
            'games' => $table('games', "$game, extract_v UInt8, parser_version LowCardinality(String), added_at DateTime DEFAULT now()",
                'replay_id', 'ReplacingMergeTree(added_at)'),

            // Each hero's position every second. est: 0 a real position, 1 a move or ability target, 2 unknown (extract_v 1)
            'hero_positions' => $table('hero_positions', "$game, blizz_id UInt32, hero UInt8, team UInt8,
                t $points, x $cells, y $cells, est Array(UInt8) CODEC(ZSTD(3))"),

            // killer_* line up; x/y where the hero died, when recorded
            'deaths' => $table('deaths', "$game, t UInt16, victim_blizz_id UInt32, victim_hero UInt8, victim_team UInt8,
                killer_blizz_ids Array(UInt32), killer_heroes Array(UInt8), x Nullable(UInt8), y Nullable(UInt8), fractional_hero UInt8",
                'replay_id, victim_blizz_id, t'),

            'team_levels' => $table('team_levels', "$game, team UInt8, level UInt8, t UInt16", 'replay_id, team, level'),

            // Map objectives, camps (value = camp id), towns (value = town id) and buildings, told apart by kind
            'objectives' => $table('objectives', "$game, kind LowCardinality(String), type LowCardinality(String), team Nullable(UInt8), t UInt16,
                player_blizz_id Nullable(UInt32), value Nullable(Int32), x Nullable(UInt8), y Nullable(UInt8)", 'replay_id, t'),

            // Map objectives, bosses and pushing mercenaries (extract_v 6 on), with their recorded path
            'objective_units' => $table('objective_units', "$game, name LowCardinality(String), kind LowCardinality(String), team Nullable(UInt8),
                born_t UInt16, born_x Nullable(UInt8), born_y Nullable(UInt8), died_t Nullable(UInt16), died_x Nullable(UInt8), died_y Nullable(UInt8),
                killer_blizz_id Nullable(UInt32), killer_team Nullable(UInt8), t $points, x $cells, y $cells", 'replay_id, born_t'),

            // Per minute counts; travel from move orders (DocRows.Travel)
            'activity' => $table('activity', "$game, blizz_id UInt32, hero UInt8,
                cmds_per_min Array(UInt16), camera_moves_per_min Array(UInt16), pings_per_min Array(UInt16),
                travel_s UInt16, unmounted_travel_s UInt16, unmounted_trips Array(Tuple(t UInt16, dur UInt16))"),

            // One row per player, ability link and command index; casts per DocRows.Casts
            'ability_usage' => $table('ability_usage', "$game, blizz_id UInt32, hero UInt8, abil_link UInt32, abil_idx UInt8,
                uses UInt32, first_use UInt16, casts UInt32, presses_per_min Array(UInt16), casts_per_min Array(UInt16)",
                'replay_id, blizz_id, abil_link, abil_idx'),

            'disconnects' => $table('disconnects', "$game, blizz_id UInt32, t UInt16, kind LowCardinality(String)", 'replay_id, blizz_id, t'),

            // Talent pick times of the season backfill's games, for one hp.games update when it's done (dropped after);
            // the coaching views read them meanwhile
            'talent_times_backfill' => $table('talent_times_backfill', 'replay_id UInt32, blizz_id UInt32, talent_times Array(UInt16)'),

            // Map data, built once (HeroesProfileDeepAnalytics README): lanes in minion walking order, the cells near
            // each lane, merc camp spots, bush cells, and where each team's heroes first appear
            'map_lanes' => $table('map_lanes', 'game_map UInt8, lane UInt8, lane_name LowCardinality(String), seq UInt16, x UInt8, y UInt8',
                'game_map, lane, seq'),
            'map_lane_cells' => $table('map_lane_cells', 'game_map UInt8, x UInt8, y UInt8, lane UInt8, lane_name LowCardinality(String), dist Float32, progress Float32',
                'game_map, x, y'),
            'map_camps' => $table('map_camps', 'game_map UInt8, type LowCardinality(String), x UInt8, y UInt8, captures UInt32', 'game_map, type'),
            'map_bushes' => $table('map_bushes', 'game_map UInt8, x UInt8, y UInt8', 'game_map, x, y'),
            'map_bases' => $table('map_bases', 'game_map UInt8, team UInt8, x UInt8, y UInt8', 'game_map, team'),
        ];
    }

    /**
     * MySQL heroesprofile.ability_links on the database VM, as a dictionary re-read hourly, so a newly mapped build shows
     * up on its own. Read through the mysql_lookups named collection (MySQL user hp_lookups: SELECT on the lookup tables
     * only), so the VM only; the test container gets ABILITY_LINKS_TABLE instead.
     */
    public const ABILITY_LINKS_DICTIONARY = <<<'SQL'
        CREATE DICTIONARY IF NOT EXISTS hp_deep.ability_links
        (
            build UInt32, abil_link UInt16, ability_id String, hero_id Nullable(UInt32), slot Nullable(String), name Nullable(String),
            cooldown Nullable(Float32), charges Nullable(UInt8)
        )
        PRIMARY KEY build, abil_link
        SOURCE(MYSQL(NAME mysql_lookups TABLE 'ability_links'))
        LIFETIME(MIN 3000 MAX 3600)
        LAYOUT(COMPLEX_KEY_HASHED())
        SQL;

    public const ABILITY_LINKS_TABLE = <<<'SQL'
        CREATE TABLE IF NOT EXISTS hp_deep.ability_links
        (
            build UInt32, abil_link UInt16, ability_id String, hero_id Nullable(UInt32), slot Nullable(String), name Nullable(String),
            cooldown Nullable(Float32), charges Nullable(UInt8)
        )
        ENGINE = MergeTree ORDER BY (build, abil_link)
        SQL;

    /** Each build's version and build number by season_game_versions id, as hp.games' game_version_id: for ability_links (per build) */
    public const GAME_VERSIONS_DICTIONARY = <<<'SQL'
        CREATE DICTIONARY IF NOT EXISTS hp_deep.game_versions
        (
            id UInt64, game_version String, build UInt32
        )
        PRIMARY KEY id
        SOURCE(MYSQL(NAME mysql_lookups TABLE 'season_game_versions'))
        LIFETIME(MIN 3000 MAX 3600)
        LAYOUT(HASHED())
        SQL;

    public const GAME_VERSIONS_TABLE = <<<'SQL'
        CREATE TABLE IF NOT EXISTS hp_deep.game_versions
        (
            id UInt64, game_version String, build UInt32
        )
        ENGINE = MergeTree ORDER BY id
        SQL;
}
