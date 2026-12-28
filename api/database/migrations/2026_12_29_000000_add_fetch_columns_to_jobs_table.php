<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddFetchColumnsToJobsTable extends Migration
{
    /**
     * 取得元ごとの外部 ID を一意にして、同じ求人の二重登録を防ぎます。
     * last_seen_at は、取得元で削除された求人を見分けるために使います。最初に取得した日時は created_at です。
     * 外部 ID のない既存の行は NULL のままで、一意制約の対象になりません。
     *
     * @return void
     */
    public function up(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->string('external_id', 100)->nullable()->comment('取得元が付けた求人の ID');
            $table->mediumText('raw_payload')->nullable()->comment('取得した求人1件分の JSON');
            $table->timestamp('last_seen_at')->nullable()->comment('取得元で最後に確認した日時');

            $table->unique(['site_id', 'external_id']);
        });
    }

    /**
     * MySQL は一意制約を足すと site_id の外部キーの索引を消すため、外部キーを張り直してから戻します。
     * 索引を足すだけでは、もう一度適用して戻すときに同じ名前の索引が残って失敗します。
     *
     * @return void
     */
    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->dropForeign(['site_id']);
            $table->dropUnique(['site_id', 'external_id']);
            $table->foreign('site_id')->references('id')->on('sites')->onDelete('cascade');
            $table->dropColumn(['external_id', 'raw_payload', 'last_seen_at']);
        });
    }
}
