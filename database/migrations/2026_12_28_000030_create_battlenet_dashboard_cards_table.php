<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBattlenetDashboardCardsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::connection('heroesprofile')->create('battlenet_dashboard_cards', function (Blueprint $table) {
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->integer('dashboard_card_id', true);
            $table->integer('battlenet_accounts_id');
            // The board it's on (battlenet_dashboard_boards)
            $table->integer('board_id');
            $table->string('card_type');
            // Stacking order, lowest at the back
            $table->integer('position')->default(0);
            // Canvas px of the top-left corner, and width in px
            $table->integer('x')->default(0);
            $table->integer('y')->default(0);
            $table->smallInteger('width')->default(400);
            // Notes, text and shapes only; a card's height follows its content
            $table->smallInteger('height')->nullable();
            // Percent, 20-100
            $table->tinyInteger('opacity')->default(100);
            // Contents' size in percent, 50-100
            $table->tinyInteger('scale')->default(100);
            // When a card loads its data: smart (once in view), auto (always) or manual (on Load)
            $table->string('load_mode', 6)->default('smart');
            $table->json('filters')->nullable();
            // A free item's text and look (config/dashboard.php items)
            $table->json('content')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            // Indexes
            $table->index(['battlenet_accounts_id', 'position'], 'battlenet_accounts_id_position');
            $table->index(['board_id', 'position'], 'board_id_position');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::connection('heroesprofile')->dropIfExists('battlenet_dashboard_cards');
    }
}
