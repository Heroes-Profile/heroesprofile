<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBattlenetDashboardAccountsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::connection('heroesprofile')->create('battlenet_dashboard_accounts', function (Blueprint $table) {
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->integer('battlenet_accounts_id')->primary();
            // The Board Terms they agreed to (config dashboard.terms_version)
            $table->integer('terms_version')->nullable();
            $table->dateTime('terms_accepted_at')->nullable();
            // Banned from dashboards; the reason is shown to them
            $table->dateTime('banned_at')->nullable();
            $table->string('ban_reason', 500)->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            // Indexes
            $table->index('banned_at', 'banned_at');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::connection('heroesprofile')->dropIfExists('battlenet_dashboard_accounts');
    }
}
