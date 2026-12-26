<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Hero, role and map leaderboards split by each player's Player Rank, written by CalculateLeaderboards
// next to the leaderboard table: the top 500 of each rank, rank counted from 1 within it.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leaderboard_player_rank', function (Blueprint $table) {
            $table->engine = 'InnoDB ROW_FORMAT=COMPRESSED';
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->integer('leaderboard_player_rank_id', true);
            $table->integer('game_type');
            $table->integer('season');
            $table->integer('type');
            $table->integer('stack_size')->default(0);
            // HP Player Rank when the board was written: 1 Bronze ... 6 Master
            $table->unsignedTinyInteger('player_league_tier');
            $table->integer('rank');
            // The board's lowest group requirement; everyone on it met that
            $table->unsignedInteger('min_games_required')->nullable();
            $table->string('split_battletag')->nullable();
            $table->string('battletag');
            $table->unsignedInteger('blizz_id');
            $table->unsignedTinyInteger('region');
            $table->double('win_rate')->nullable();
            $table->integer('win')->nullable();
            $table->integer('loss')->nullable();
            $table->integer('games_played')->nullable();
            $table->double('conservative_rating');
            $table->double('rating')->nullable();
            $table->double('normalized_rating')->nullable();
            $table->tinyInteger('most_played_hero')->nullable();
            $table->integer('level_one')->nullable();
            $table->integer('level_four')->nullable();
            $table->integer('level_seven')->nullable();
            $table->integer('level_ten')->nullable();
            $table->integer('level_thirteen')->nullable();
            $table->integer('level_sixteen')->nullable();
            $table->integer('level_twenty')->nullable();
            $table->integer('hero_build_games_played')->nullable();

            $table->unique(['game_type', 'season', 'type', 'stack_size', 'player_league_tier', 'rank'], 'board_tier_rank');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leaderboard_player_rank');
    }
};
