<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// One row per ban, pick, undo and finished draft made on the Drafter, with the suggestion list shown at that moment.
// No account, IP, BattleTag or typed name. A finished draft (the "complete" row: all 16 steps in order, the map, who
// had first pick, the time) can be matched to its replay later.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('heroesprofile_logs.drafter_ai_decisions', function (Blueprint $table) {
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->bigIncrements('drafter_ai_decision_id');
            // Random per page load, and per draft (New draft starts a new one)
            $table->uuid('session_id');
            $table->uuid('draft_id');
            // choice (a ban or pick), skip_ban, undo or complete
            $table->string('event', 12);
            // 0-15 in Storm League order: the step acted on. For undo, the step gone back to; 16 for complete
            $table->unsignedTinyInteger('step');
            // Whose step it is: you or enemy; null for complete
            $table->string('acting_team', 5)->nullable();
            $table->string('first_pick', 5);
            // Hero ids by step before this event; null for a skipped ban
            $table->json('draft');
            // The hero banned or picked; null for skip_ban, undo and complete
            $table->unsignedSmallInteger('hero_id')->nullable();
            // Where it was clicked: list (the suggestions), board (the hero board) or skip (No Ban)
            $table->string('chosen_via', 8)->nullable();
            // 1-based place of the chosen hero in ai_suggestions; null when it wasn't there or the list wasn't ready.
            // It was on screen when ai_rank <= ai_shown
            $table->unsignedTinyInteger('ai_rank')->nullable();
            // ready, searching, off (models not loaded) or error
            $table->string('ai_status', 10);
            // The whole list in the order shown, for a choice or skip_ban made while it was ready. "win" is always
            // your team's estimated win chance if that hero is taken.
            // Your steps, best first: [{"hero": id, "win": projected final win chance from the search (with the
            //   matched players' skill), "share": share of the search's visits}, ...]
            // Enemy steps, most likely first: [{"hero": id, "likely": how likely they take it, "win": your win
            //   chance right after it, no lookahead (null on bans)}, ...]
            $table->json('ai_suggestions')->nullable();
            // How many of ai_suggestions were on screen, from the top
            $table->unsignedTinyInteger('ai_shown')->nullable();
            // Your team's estimated win chance as shown: before this step, or of the finished draft for complete
            $table->decimal('ai_value', 5, 4)->nullable();
            $table->unsignedInteger('ai_sims')->nullable();
            $table->unsignedInteger('ai_ms')->nullable();
            $table->string('ai_map', 40)->nullable();
            // The rank chosen on the setup screen: low (Bronze, Silver), mid (Gold, Platinum) or high (Diamond, Master)
            $table->string('ai_tier', 4)->nullable();
            // The model release (public/draft-ai/manifest.json)
            $table->string('model_version', 32)->nullable();
            // Whether any player name was typed, then how many were matched to an account on your team and on the
            // enemy's, and how many picks the visitor put on a named player. Counts only
            $table->boolean('players_entered')->default(false);
            $table->unsignedTinyInteger('players_yours')->default(0);
            $table->unsignedTinyInteger('players_enemy')->default(0);
            $table->unsignedTinyInteger('players_pinned')->default(0);
            // The matched players' region (1 NA, 2 EU, 3 KR, 5 CN) when any were matched
            $table->unsignedTinyInteger('players_region')->nullable();
            $table->timestamp('date_time')->useCurrent();

            $table->index('draft_id', 'draftId');
            $table->index('date_time', 'dateTime');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('heroesprofile_logs.drafter_ai_decisions');
    }
};
