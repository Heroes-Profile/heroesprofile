<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each change log email sent: which entries (config/api_changelog.php ids) it carried
 * and to how many accounts. An entry in no row here is unsent.
 */
return new class extends Migration
{
    private const CONNECTION = 'heroesprofile_api';

    public function up(): void
    {
        if (Schema::connection(self::CONNECTION)->hasTable('api_changelog_sends')) {
            return;
        }

        Schema::connection(self::CONNECTION)->create('api_changelog_sends', function (Blueprint $table) {
            $table->bigIncrements('id');

            // digest: the email about new changes. announcement: the one-off launch email.
            $table->string('kind', 20)->default('digest');

            $table->json('entry_ids');
            $table->unsignedInteger('recipients')->default(0);

            $table->unsignedInteger('performed_by')->nullable();

            $table->timestamp('sent_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection(self::CONNECTION)->dropIfExists('api_changelog_sends');
    }
};
