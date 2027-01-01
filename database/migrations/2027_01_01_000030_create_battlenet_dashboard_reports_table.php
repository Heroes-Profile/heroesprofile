<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBattlenetDashboardReportsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::connection('heroesprofile')->create('battlenet_dashboard_reports', function (Blueprint $table) {
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->integer('report_id', true);
            $table->integer('board_id');
            // Of its published copy, not its share link
            $table->boolean('published')->default(false);
            // Who reported it
            $table->integer('battlenet_accounts_id');
            $table->string('reason', 500);
            // An admin has looked at it
            $table->dateTime('resolved_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            // Indexes
            $table->unique(['board_id', 'published', 'battlenet_accounts_id'], 'board_id_published_battlenet_accounts_id');
            $table->index('resolved_at', 'resolved_at');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::connection('heroesprofile')->dropIfExists('battlenet_dashboard_reports');
    }
}
