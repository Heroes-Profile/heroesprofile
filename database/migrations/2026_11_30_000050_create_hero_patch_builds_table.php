<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every talent path a hero was played with, per patch, game type and region; 0 is a level the game didn't reach.
 * Partial paths are kept: the Win chance algorithm shares them out between the full builds they could have become.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::connection('heroesprofile_globals')->statement(<<<'SQL'
            CREATE TABLE `hero_patch_builds` (
                `hero` tinyint unsigned NOT NULL,
                `game_version` int NOT NULL,
                `game_type` tinyint NOT NULL,
                `region` tinyint unsigned NOT NULL,
                `level_one` int NOT NULL DEFAULT 0,
                `level_four` int NOT NULL DEFAULT 0,
                `level_seven` int NOT NULL DEFAULT 0,
                `level_ten` int NOT NULL DEFAULT 0,
                `level_thirteen` int NOT NULL DEFAULT 0,
                `level_sixteen` int NOT NULL DEFAULT 0,
                `level_twenty` int NOT NULL DEFAULT 0,
                `games` int unsigned NOT NULL DEFAULT 0,
                `wins` int unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`hero`, `game_version`, `game_type`, `region`, `level_one`, `level_four`, `level_seven`, `level_ten`, `level_thirteen`, `level_sixteen`, `level_twenty`)
            ) ENGINE=InnoDB ROW_FORMAT=COMPRESSED DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
            SQL);
    }

    public function down(): void
    {
        Schema::connection('heroesprofile_globals')->dropIfExists('hero_patch_builds');
    }
};
