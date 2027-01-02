<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBattlenetPublishedBoardsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::connection('heroesprofile')->create('battlenet_published_boards', function (Blueprint $table) {
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->integer('published_id', true);
            // Null for one of the site's examples, which is no account's: battlenet_accounts_id is 0
            $table->integer('board_id')->nullable();
            // Its key in config/site_dashboard.php
            $table->string('example', 50)->nullable();
            $table->integer('battlenet_accounts_id');
            // What the public list shows and searches, from the approved version; empty until the first is approved
            $table->string('name', 100)->nullable();
            $table->string('description', 500)->nullable();
            $table->json('tags')->nullable();
            // Whose art the row has
            $table->string('hero', 45)->nullable();
            $table->json('heroes')->nullable();
            $table->json('maps')->nullable();
            // manual or workflow; both for an example
            $table->string('style', 10)->nullable();
            // The published board its board was saved from
            $table->integer('copied_from')->nullable();
            $table->text('words')->nullable();
            // Frozen copies, as App\Support\PublishedBoard makes them: the approved one, and the one sent for approval
            $table->json('live')->nullable();
            // What its cards in the list showed when an admin approved it or last updated it, and when
            $table->json('snapshot')->nullable();
            $table->dateTime('live_at')->nullable();
            $table->json('waiting')->nullable();
            $table->dateTime('waiting_at')->nullable();
            // What the automatic check says of the waiting one, for the admin: { allowed, summary, problems }; null when it wasn't checked
            $table->json('waiting_check')->nullable();
            // The waiting copy was turned down
            $table->dateTime('rejected_at')->nullable();
            $table->string('rejected_reason', 500)->nullable();
            // Off the list because of reports, until an admin looks at it
            $table->dateTime('reported_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            // Indexes
            $table->unique('board_id', 'board_id');
            $table->unique('example', 'example');
            $table->index('battlenet_accounts_id', 'battlenet_accounts_id');
            $table->index('live_at', 'live_at');
            $table->index('waiting_at', 'waiting_at');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::connection('heroesprofile')->dropIfExists('battlenet_published_boards');
    }
}
