<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateJobPostingsTable extends Migration
{
    /**
     * 職種、契約形態、リモート勤務の形態は、App\\Enums の値を持つ。
     *
     * @return void
     */
    public function up(): void
    {
        Schema::create('job_postings', function (Blueprint $table) {
            $table->id();
            /** 1件の応答から求人が重複して作られないようにする */
            $table->foreignId('fetched_job_id')->unique()->constrained();
            $table->foreignId('company_id')->index()->constrained();
            $table->string('title')->comment('日本語に訳した題名');
            $table->mediumText('description')->comment('日本語に訳した仕事内容');
            $table->unsignedTinyInteger('category')->index()->comment('職種');
            $table->unsignedTinyInteger('contract_type')->index()->comment('契約形態');
            $table->unsignedTinyInteger('remote_type')->index()->comment('リモート勤務の形態');
            /** 金額は丸め誤差が出ないように decimal にする */
            $table->decimal('salary_min', 12, 2)->nullable()->comment('報酬の下限');
            $table->decimal('salary_max', 12, 2)->nullable()->comment('報酬の上限');
            $table->char('salary_currency', 3)->nullable()->comment('報酬の通貨 (ISO 4217)');
            $table->string('salary_interval', 10)->nullable()->comment('報酬の支払い間隔 (year, month, hour)');
            $table->string('salary_text')->nullable()->comment('取得元の報酬の表記');
            $table->date('published_on')->nullable()->index()->comment('取得元が公開した日');
            $table->string('image_url')->nullable()->comment('画像の URL');
            $table->timestamps();

            /** 通貨と支払い間隔が違う金額は比べられないため、この順で絞ってから並べる */
            $table->index(['salary_currency', 'salary_interval', 'salary_min']);
        });
    }

    /**
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('job_postings');
    }
}
