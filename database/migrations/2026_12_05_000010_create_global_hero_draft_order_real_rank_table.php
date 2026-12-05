<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * global_hero_draft_order for Storm League by real rank. Each ranked player on the drafting team adds 0.2 of a pick
 * or ban in their own tier. real_league_tier is 1 bronze to 6 master, 7 grandmaster.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::connection('heroesprofile_globals')->statement(<<<'SQL'
            CREATE TABLE `global_hero_draft_order_real_rank` (
                `global_hero_draft_order_real_rank_id` bigint NOT NULL AUTO_INCREMENT,
                `game_version` int NOT NULL,
                `real_league_tier` tinyint NOT NULL,
                `game_map` tinyint NOT NULL,
                `region` int NOT NULL,
                `hero` tinyint NOT NULL,
                `pick_number` tinyint NOT NULL,
                `win_loss` tinyint NOT NULL,
                `count` double NOT NULL DEFAULT 0,
                PRIMARY KEY (`global_hero_draft_order_real_rank_id`, `game_version`),
                KEY `Index_Count` (`game_version`, `real_league_tier`, `game_map`, `region`, `hero`, `pick_number`, `win_loss`, `count`),
                UNIQUE KEY `unique` (`game_version`, `real_league_tier`, `game_map`, `region`, `hero`, `pick_number`, `win_loss`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
            PARTITION BY RANGE (`game_version`) (
                PARTITION p_270 VALUES LESS THAN (271),
                PARTITION p_future VALUES LESS THAN MAXVALUE
            )
            SQL);
    }

    public function down(): void
    {
        Schema::connection('heroesprofile_globals')->dropIfExists('global_hero_draft_order_real_rank');
    }
};
