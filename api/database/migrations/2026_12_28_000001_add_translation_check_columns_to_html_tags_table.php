<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddTranslationCheckColumnsToHtmlTagsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('html_tags', function (Blueprint $table) {
            /** 翻訳の成否と関係なく件数を数えられるように、translation_failed_at とは別に持つ */
            $table->string('suspicious_input')->nullable()->index();
            $table->string('translation_failed_reason')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('html_tags', function (Blueprint $table) {
            $table->dropIndex(['suspicious_input']);
            $table->dropColumn(['suspicious_input', 'translation_failed_reason']);
        });
    }
}
