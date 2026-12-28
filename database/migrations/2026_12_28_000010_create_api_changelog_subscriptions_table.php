<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Accounts that opted in to the API change emails. Opted out is no row.
 * Mail only goes to accounts with plan access; a row without it just waits.
 */
return new class extends Migration
{
    private const CONNECTION = 'heroesprofile_api';

    public function up(): void
    {
        if (Schema::connection(self::CONNECTION)->hasTable('api_changelog_subscriptions')) {
            return;
        }

        Schema::connection(self::CONNECTION)->create('api_changelog_subscriptions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('api_account_id');

            // 1: every endpoint. 0: only those in `endpoints`. Whole-API changes go to both.
            $table->boolean('all_endpoints')->default(true);

            // all_endpoints: which changes, {"types": [...], "breaking_only": bool}. Null for every change.
            $table->json('filter')->nullable();

            // Chosen endpoints: spec path => the same filter, or null for every change, e.g. {"/heroes/stats": null}.
            // Null when all_endpoints.
            $table->json('endpoints')->nullable();

            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();

            $table->unique('api_account_id', 'uniq_changelog_subscription_account');
        });
    }

    public function down(): void
    {
        Schema::connection(self::CONNECTION)->dropIfExists('api_changelog_subscriptions');
    }
};
