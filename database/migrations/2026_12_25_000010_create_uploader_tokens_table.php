<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The uploader's optional Battle.net sign-in (its overlay's "you" parts): one row per signed-in uploader, the token
    // only as its SHA-256. Signing out, from the uploader or the account page, deletes the row
    public function up()
    {
        Schema::create('uploader_tokens', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->integer('uploader_token_id', true);
            $table->integer('battlenet_accounts_id');
            $table->char('token_hash', 64);
            $table->string('device_name', 100)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->unique('token_hash', 'token_hash');
            $table->index('battlenet_accounts_id', 'battlenet_accounts_id');
        });
    }

    public function down()
    {
        Schema::dropIfExists('uploader_tokens');
    }
};
