<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSeasonGameVersionsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('season_game_versions', function (Blueprint $table) {
            $table->engine = 'InnoDB ROW_FORMAT=COMPRESSED';
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->integer('id', true);
            $table->integer('season');
            // As the replay reports it; the parser looks builds up by this
            $table->string('game_version', 45);
            // The real version: 2015 replays report 0.13.x / 0.14.x as 13.x / 14.x
            $table->string('version', 45)->storedAs('if(cast(substring_index(`game_version`,_utf8mb4\'.\',1) as unsigned) > 2,concat(_utf8mb4\'0.\',substring_index(`game_version`,_utf8mb4\'.\',2),_utf8mb4\'.\',substring_index(`game_version`,_utf8mb4\'.\',-(1))),`game_version`)');
            $table->integer('major')->storedAs('cast(substring_index(`version`,_utf8mb4\'.\',1) as unsigned)')->nullable();
            $table->integer('minor')->storedAs('cast(substring_index(substring_index(`version`,_utf8mb4\'.\',-(3)),_utf8mb4\'.\',1) as unsigned)')->nullable();
            $table->integer('patch')->storedAs('cast(substring_index(substring_index(`version`,_utf8mb4\'.\',-(2)),_utf8mb4\'.\',1) as unsigned)')->nullable();
            $table->integer('build')->storedAs('cast(substring_index(`version`,_utf8mb4\'.\',-(1)) as unsigned)')->nullable();
            // When the build was first seen by the parser (BackendServerApplication)
            $table->dateTime('date_added')->nullable();
            // When the patch came out. Set with date_added for new builds; older builds have their first game, backfilled
            $table->dateTime('patch_release_date')->nullable();
            $table->tinyInteger('valid_globals')->nullable()->default(1);
            $table->mediumText('patch_notes_url')->nullable();

            $table->index('valid_globals', 'globals');
            $table->index(['season', 'game_version'], 'unique');
            $table->unique('game_version', 'uq_season_game_versions_game_version');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('season_game_versions');
    }
}
