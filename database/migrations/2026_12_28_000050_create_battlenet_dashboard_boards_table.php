<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBattlenetDashboardBoardsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::connection('heroesprofile')->create('battlenet_dashboard_boards', function (Blueprint $table) {
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->integer('board_id', true);
            $table->integer('battlenet_accounts_id');
            $table->string('name', 100);
            // Order in the board list
            $table->integer('position')->default(0);
            // Where the board opens: { x, y, zoom }; null fits the whole board
            $table->json('home')->nullable();
            // Named views: [{ id, name, x, y, zoom }]
            $table->json('spots')->nullable();
            // How to use the board, step by step: [{ text, cards }], cards by id
            $table->json('instructions')->nullable();
            // The read-only share link's token; null when not shared
            $table->string('share_token', 64)->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            // Indexes
            $table->index(['battlenet_accounts_id', 'position'], 'battlenet_accounts_id_position');
            $table->unique('share_token', 'share_token');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::connection('heroesprofile')->dropIfExists('battlenet_dashboard_boards');
    }
}
