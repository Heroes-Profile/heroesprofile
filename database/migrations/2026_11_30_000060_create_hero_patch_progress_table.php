<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The HeroPatchStats job's watermark: the highest replayID already counted into the hero_patch tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::connection('heroesprofile_globals')->statement(<<<'SQL'
            CREATE TABLE `hero_patch_progress` (
                `id` tinyint unsigned NOT NULL,
                `last_replay_id` int unsigned NOT NULL DEFAULT 0,
                `updated_at` datetime NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
            SQL);
    }

    public function down(): void
    {
        Schema::connection('heroesprofile_globals')->dropIfExists('hero_patch_progress');
    }
};
