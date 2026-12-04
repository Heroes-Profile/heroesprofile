<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A hero's games and wins with each other hero on its team (ally = 1) and against each hero on the other team
 * (ally = 0), per patch, game type and region. Mirror games are left out for the mirrored hero.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::connection('heroesprofile_globals')->statement(<<<'SQL'
            CREATE TABLE `hero_patch_matchups` (
                `hero` tinyint unsigned NOT NULL,
                `game_version` int NOT NULL,
                `game_type` tinyint NOT NULL,
                `region` tinyint unsigned NOT NULL,
                `other_hero` tinyint unsigned NOT NULL,
                `ally` tinyint unsigned NOT NULL,
                `games` int unsigned NOT NULL DEFAULT 0,
                `wins` int unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`hero`, `game_version`, `game_type`, `region`, `other_hero`, `ally`)
            ) ENGINE=InnoDB ROW_FORMAT=COMPRESSED DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
            SQL);
    }

    public function down(): void
    {
        Schema::connection('heroesprofile_globals')->dropIfExists('hero_patch_matchups');
    }
};
