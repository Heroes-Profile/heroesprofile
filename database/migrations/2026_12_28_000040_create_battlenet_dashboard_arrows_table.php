<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBattlenetDashboardArrowsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::connection('heroesprofile')->create('battlenet_dashboard_arrows', function (Blueprint $table) {
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->integer('arrow_id', true);
            $table->integer('battlenet_accounts_id');
            // The board it's on (battlenet_dashboard_boards)
            $table->integer('board_id');
            // Each end: a card and the side it leaves from (row-N for one build of a builds list), or a free point on the canvas
            $table->integer('source_card_id')->nullable();
            $table->string('source_side', 6)->nullable();
            $table->integer('source_x')->nullable();
            $table->integer('source_y')->nullable();
            $table->integer('target_card_id')->nullable();
            $table->string('target_side', 6)->nullable();
            $table->integer('target_x')->nullable();
            $table->integer('target_y')->nullable();
            $table->string('label')->nullable();
            // A workflow: what the arrow passes from its source card to its target (hero, map, role, player, build)
            $table->string('pass', 10)->nullable();
            // path, color, width, dashed, heads (config/dashboard.php arrows)
            $table->json('style')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            // Indexes
            $table->index('battlenet_accounts_id', 'battlenet_accounts_id');
            $table->index('board_id', 'board_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::connection('heroesprofile')->dropIfExists('battlenet_dashboard_arrows');
    }
}
