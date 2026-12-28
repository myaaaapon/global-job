<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddUniqueNameToSitesTable extends Migration
{
    /**
     * 取得元はサイトの名前で対応させるため、同じ名前の行が2つできないようにします。
     * 2つできると site_id が分かれ、jobs の一意制約では二重登録を防げません。
     *
     * @return void
     */
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->unique('name');
        });
    }

    /**
     * @return void
     */
    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropUnique(['name']);
        });
    }
}
