<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How often a hero was picked or banned at each draft slot, and how often that team won, per patch, game type and region.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::connection('heroesprofile_globals')->statement(<<<'SQL'
            CREATE TABLE `hero_patch_draft_order` (
                `hero` tinyint unsigned NOT NULL,
                `game_version` int NOT NULL,
                `game_type` tinyint NOT NULL,
                `region` tinyint unsigned NOT NULL,
                `pick_number` tinyint unsigned NOT NULL,
                `games` int unsigned NOT NULL DEFAULT 0,
                `wins` int unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`hero`, `game_version`, `game_type`, `region`, `pick_number`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
            SQL);
    }

    public function down(): void
    {
        Schema::connection('heroesprofile_globals')->dropIfExists('hero_patch_draft_order');
    }
};
