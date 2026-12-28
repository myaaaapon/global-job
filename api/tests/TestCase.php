<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    /**
     * RefreshDatabase が走る前に接続先を確かめる。
     * config:cache が残っていると phpunit.xml の指定が効かず、開発用 DB が消えるため。
     *
     * @return array
     * @throws RuntimeException インメモリの SQLite 以外に接続している場合
     */
    protected function setUpTraits()
    {
        $connection = config('database.default');
        $database = config("database.connections.{$connection}.database");

        if ($connection !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(
                "テストはインメモリの SQLite でのみ実行する（現在: {$connection} / {$database}）。php artisan config:clear を実行する。"
            );
        }

        return parent::setUpTraits();
    }
}
