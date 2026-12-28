<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddTranslationFailedAtToHtmlTagsTable extends Migration
{
    /**
     * 翻訳できない求人を毎回送り直して課金が続くことと、後続が止まることを防ぎます。
     *
     * @return void
     */
    public function up(): void
    {
        Schema::table('html_tags', function (Blueprint $table) {
            $table->timestamp('translation_failed_at')->nullable()->comment('翻訳に失敗した日時');
        });
    }

    /**
     * マイグレーションをロールバックします。
     *
     * @return void
     */
    public function down(): void
    {
        Schema::table('html_tags', function (Blueprint $table) {
            $table->dropColumn('translation_failed_at');
        });
    }
}
