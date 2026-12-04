<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A hero's games and wins by the size of the party playing it (1 = solo), per patch, game type and region.
 * Old replays have no party size stored (player.stack_size is NULL); those games aren't in this table.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::connection('heroesprofile_globals')->statement(<<<'SQL'
            CREATE TABLE `hero_patch_party` (
                `hero` tinyint unsigned NOT NULL,
                `game_version` int NOT NULL,
                `game_type` tinyint NOT NULL,
                `region` tinyint unsigned NOT NULL,
                `party_size` tinyint unsigned NOT NULL,
                `games` int unsigned NOT NULL DEFAULT 0,
                `wins` int unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`hero`, `game_version`, `game_type`, `region`, `party_size`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
            SQL);
    }

    public function down(): void
    {
        Schema::connection('heroesprofile_globals')->dropIfExists('hero_patch_party');
    }
};
