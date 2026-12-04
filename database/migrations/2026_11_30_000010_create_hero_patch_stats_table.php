<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One hero's games on one patch, game type and region, counted from the raw replay tables by the HeroPatchStats VM job
 * (every patch since launch, late uploads included). Mirror games are left out. game_version is season_game_versions.id.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::connection('heroesprofile_globals')->statement(<<<'SQL'
            CREATE TABLE `hero_patch_stats` (
                `hero` tinyint unsigned NOT NULL,
                `game_version` int NOT NULL,
                `game_type` tinyint NOT NULL,
                `region` tinyint unsigned NOT NULL,
                `games` int unsigned NOT NULL DEFAULT 0,
                `wins` int unsigned NOT NULL DEFAULT 0,
                `bans` int unsigned NOT NULL DEFAULT 0,
                `game_time` bigint unsigned NOT NULL DEFAULT 0,
                `assists` bigint unsigned NOT NULL DEFAULT 0,
                `clutch_heals` bigint unsigned NOT NULL DEFAULT 0,
                `creep_damage` bigint unsigned NOT NULL DEFAULT 0,
                `damage_taken` bigint unsigned NOT NULL DEFAULT 0,
                `deaths` bigint unsigned NOT NULL DEFAULT 0,
                `escapes` bigint unsigned NOT NULL DEFAULT 0,
                `experience_contribution` bigint unsigned NOT NULL DEFAULT 0,
                `first_to_ten` bigint unsigned NOT NULL DEFAULT 0,
                `healing` bigint unsigned NOT NULL DEFAULT 0,
                `hero_damage` bigint unsigned NOT NULL DEFAULT 0,
                `highest_kill_streak` bigint unsigned NOT NULL DEFAULT 0,
                `kills` bigint unsigned NOT NULL DEFAULT 0,
                `merc_camp_captures` bigint unsigned NOT NULL DEFAULT 0,
                `minion_damage` bigint unsigned NOT NULL DEFAULT 0,
                `multikill` bigint unsigned NOT NULL DEFAULT 0,
                `outnumbered_deaths` bigint unsigned NOT NULL DEFAULT 0,
                `physical_damage` bigint unsigned NOT NULL DEFAULT 0,
                `protection_allies` bigint unsigned NOT NULL DEFAULT 0,
                `regen_globes` bigint unsigned NOT NULL DEFAULT 0,
                `rooting_enemies` bigint unsigned NOT NULL DEFAULT 0,
                `self_healing` bigint unsigned NOT NULL DEFAULT 0,
                `siege_damage` bigint unsigned NOT NULL DEFAULT 0,
                `silencing_enemies` bigint unsigned NOT NULL DEFAULT 0,
                `spell_damage` bigint unsigned NOT NULL DEFAULT 0,
                `structure_damage` bigint unsigned NOT NULL DEFAULT 0,
                `stunning_enemies` bigint unsigned NOT NULL DEFAULT 0,
                `summon_damage` bigint unsigned NOT NULL DEFAULT 0,
                `takedowns` bigint unsigned NOT NULL DEFAULT 0,
                `teamfight_damage_taken` bigint unsigned NOT NULL DEFAULT 0,
                `teamfight_escapes` bigint unsigned NOT NULL DEFAULT 0,
                `teamfight_healing` bigint unsigned NOT NULL DEFAULT 0,
                `teamfight_hero_damage` bigint unsigned NOT NULL DEFAULT 0,
                `time_cc_enemy_heroes` bigint unsigned NOT NULL DEFAULT 0,
                `time_on_fire` bigint unsigned NOT NULL DEFAULT 0,
                `time_spent_dead` bigint unsigned NOT NULL DEFAULT 0,
                `town_kills` bigint unsigned NOT NULL DEFAULT 0,
                `vengeance` bigint unsigned NOT NULL DEFAULT 0,
                `watch_tower_captures` bigint unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`hero`, `game_version`, `game_type`, `region`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
            SQL);
    }

    public function down(): void
    {
        Schema::connection('heroesprofile_globals')->dropIfExists('hero_patch_stats');
    }
};
