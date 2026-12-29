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
         * MySQL の utf8mb4_bin はバイト列の比較なので、同じ比較をする照合順序を登録する。
         */
        DB::connection()->getPdo()->sqliteCreateCollation('utf8mb4_bin', 'strcmp');

        return parent::setUpTraits();
    }
}
