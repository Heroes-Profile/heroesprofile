<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBattlenetDashboardVotesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::connection('heroesprofile')->create('battlenet_dashboard_votes', function (Blueprint $table) {
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->integer('vote_id', true);
            $table->integer('published_id');
            // Who upvoted it
            $table->integer('battlenet_accounts_id');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            // Indexes
            $table->unique(['published_id', 'battlenet_accounts_id'], 'published_id_battlenet_accounts_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::connection('heroesprofile')->dropIfExists('battlenet_dashboard_votes');
    }
}
