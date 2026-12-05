<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The dismissible notice under the nav; the row with valid = 1 shows. header_alert is the bar across the top
    public function up()
    {
        Schema::create('site_notice', function (Blueprint $table) {
            $table->engine = 'InnoDB ROW_FORMAT=COMPRESSED';
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->integer('site_notice_id', true);
            $table->longText('text')->nullable();
            $table->tinyInteger('valid')->nullable();

            $table->index('valid', 'index');
        });
    }

    public function down()
    {
        Schema::dropIfExists('site_notice');
    }
};
