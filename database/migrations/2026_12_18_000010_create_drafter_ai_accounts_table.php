<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The Drafter's player skill estimates: one row per account with recent Storm League games, each with a packed
// "card" of its estimate on every hero (decoded in the browser, resources/js/draft-ai/personal/card.ts). Filled by
// php artisan drafter:import-accounts from a published dump; a new dump replaces the table's rows.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('heroesprofile_logs.drafter_ai_accounts', function (Blueprint $table) {
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->unsignedTinyInteger('region');
            $table->unsignedInteger('blizz_id');
            // The BattleTag's two halves: Name and the number after the #. The collation makes name lookups
            // case-insensitive
            $table->string('name', 24);
            $table->unsignedInteger('discriminator');
            // HP Storm League MMR at the dump, where known
            $table->smallInteger('mmr')->nullable();
            $table->date('last_played');
            $table->unsignedInteger('games');
            $table->unsignedInteger('recent_games');
            // Three hero indices in the model's hero order
            $table->binary('top_heroes', 3, true);
            $table->binary('card');

            $table->primary(['region', 'blizz_id']);
            $table->index(['name', 'discriminator']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('heroesprofile_logs.drafter_ai_accounts');
    }
};
