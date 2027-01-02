<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBattlenetTrackedItemsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::connection('heroesprofile')->create('battlenet_tracked_items', function (Blueprint $table) {
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->integer('tracked_id', true);
            // Whose list it's on; only they see it
            $table->integer('battlenet_accounts_id');
            // What kind of thing it is, and which one: a player is 'player' and '{region}-{blizz_id}'
            $table->string('type', 30);
            $table->string('item', 100);
            // Upvotes less downvotes
            $table->integer('score')->default(0);
            // [{ id, text, at }], newest first
            $table->json('comments')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            // Indexes
            $table->unique(['battlenet_accounts_id', 'type', 'item'], 'battlenet_accounts_id_type_item');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::connection('heroesprofile')->dropIfExists('battlenet_tracked_items');
    }
}
