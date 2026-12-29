<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateFetchedJobsTable extends Migration
{
    /**
     * 取得した生の応答を、表示する求人 (job_postings) と分けて残す。
     * 翻訳は求人が作られる前に失敗し得るため、翻訳の状態はこのテーブルが持つ。
     *
     * @return void
     */
    public function up(): void
    {
        Schema::create('fetched_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_source_id')->constrained()->cascadeOnDelete();
            /** 別の ID が同じ値とみなされると別の求人を上書きするため、バイト列で比べる */
            $table->string('external_id')->collation('utf8mb4_bin')->comment('取得元が付けた求人の ID');
            $table->string('url')->comment('取得元の求人ページの URL');
            /** text の上限は 65,535 バイトで、超える求人が1件あると strict モードの MySQL では投入全体が失敗する */
            $table->mediumText('payload')->comment('取得した生の応答');
            $table->unsignedTinyInteger('language')->nullable()->comment('原文の言語');
            $table->timestamp('translation_failed_at')->nullable()->index()->comment('翻訳に失敗した日時');
            $table->string('translation_failure_reason')->nullable()->comment('翻訳に失敗した理由');
            /** 翻訳の成否と関係なく件数を数えられるように、translation_failed_at とは別に持つ */
            $table->string('suspicious_input_reason')->nullable()->index()->comment('原文に検知した不審な内容');
            $table->timestamps();

            $table->unique(['job_source_id', 'external_id']);
        });
    }

    /**
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('fetched_jobs');
    }
}
