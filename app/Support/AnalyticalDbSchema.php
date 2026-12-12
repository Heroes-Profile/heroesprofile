<?php

namespace App\Support;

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
}
