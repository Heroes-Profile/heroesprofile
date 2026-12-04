<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Replays per patch, game type and region: what hero_patch_stats' pick, ban and popularity rates divide by.
 * Old replays have no bans or draft order stored, so ban and draft-slot rates divide by the replays that have them.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::connection('heroesprofile_globals')->statement(<<<'SQL'
            CREATE TABLE `hero_patch_totals` (
                `game_version` int NOT NULL,
                `game_type` tinyint NOT NULL,
                `region` tinyint unsigned NOT NULL,
                `replays` int unsigned NOT NULL DEFAULT 0,
                `replays_with_bans` int unsigned NOT NULL DEFAULT 0,
                `replays_with_draft` int unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`game_version`, `game_type`, `region`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
            SQL);
    }

    public function down(): void
    {
        Schema::connection('heroesprofile_globals')->dropIfExists('hero_patch_totals');
    }
};
