<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * SQLite で実行できないマイグレーションの例である。
 */
return new class extends Migration {
    /**
     * @return void
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE books MODIFY title text');
    }
};
