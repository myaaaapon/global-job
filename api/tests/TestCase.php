<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    /**
     * テスト専用のデータベース。phpunit.xml と Makefile の test-db に揃える。
     */
    private const TEST_DATABASE = 'global_job_test';

    /**
     * RefreshDatabase が走る前に接続先を確かめる。
     * config:cache が残っていると phpunit.xml の指定が効かず、開発用 DB が消えるため。
     * 設定値は DATABASE_URL などで接続時に上書きされるので、使用中の DB をサーバーに問い合わせる。
     *
     * @return array
     * @throws RuntimeException MySQL のテスト専用データベース以外に接続している場合
     */
    protected function setUpTraits()
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $database = $driver === 'mysql'
            ? $connection->selectOne('select database() as name')->name
            : $connection->getDatabaseName();

        if ($driver !== 'mysql' || $database !== self::TEST_DATABASE) {
            $expected = self::TEST_DATABASE;

            throw new RuntimeException(
                "テストは MySQL の {$expected} でのみ実行する（現在: {$driver} / {$database}）。php artisan config:clear を実行する。"
            );
        }

        return parent::setUpTraits();
    }
}
