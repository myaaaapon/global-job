<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    /**
     * RefreshDatabase が走る前に接続先を確かめる。
     * config:cache が残っていると phpunit.xml の指定が効かず、開発用 DB が消えるため。
     * DATABASE_URL は設定値を接続時に上書きするので、設定ではなく接続そのものを見る。
     *
     * @return array
     * @throws RuntimeException インメモリの SQLite 以外に接続している場合
     */
    protected function setUpTraits()
    {
        $driver = DB::connection()->getDriverName();
        $database = DB::connection()->getDatabaseName();

        if ($driver !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(
                "テストはインメモリの SQLite でのみ実行する（現在: {$driver} / {$database}）。php artisan config:clear を実行する。"
            );
        }

        /**
         * Laravel 11 からは、SQLite でもマイグレーションの照合順序がそのまま SQL に書かれる。
         * SQLite の既定と同じバイト列の比較を登録する。MySQL の utf8mb4_bin は末尾の空白を無視するが、この比較は区別する。
         */
        if ($driver === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateCollation('utf8mb4_bin', 'strcmp');
        }

        return parent::setUpTraits();
    }
}
