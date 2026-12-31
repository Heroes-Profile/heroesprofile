<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBattlenetDashboardRecipesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::connection('heroesprofile')->create('battlenet_dashboard_recipes', function (Blueprint $table) {
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->integer('recipe_id', true);
            $table->integer('battlenet_accounts_id');
            $table->string('name', 60);
            // Made for one player's games (1) or everyone's (0)
            $table->boolean('for_player')->default(0);
            // As in a recipe card's filters: steps, min_games, show, value, across, compare
            $table->json('recipe');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            // Indexes
            $table->index('battlenet_accounts_id', 'battlenet_accounts_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::connection('heroesprofile')->dropIfExists('battlenet_dashboard_recipes');
    }
}
