<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class PHPStanConfigTest extends TestCase
{
    /**
     * 解析を通すために設定を緩めても気づけるように、include を解決した後の値を確かめます。
     * 基準を上げる変更は通ります。
     *
     * @return void
     */
    public function test_analysis_is_not_weaker_than_the_agreed_settings(): void
    {
        $root = dirname(__DIR__, 2);
        $process = new Process([PHP_BINARY, 'vendor/bin/phpstan', 'dump-parameters', '-c', 'phpstan.neon', '--json'], $root);
        $process->run();

        $parameters = json_decode($process->getOutput(), true);
        $this->assertIsArray($parameters, $process->getErrorOutput());
        $this->assertGreaterThanOrEqual(6, $parameters['level']);
        foreach (['app', 'phpstan', 'tests', 'database', 'routes', 'config'] as $path) {
            $this->assertContains("{$root}/{$path}", $parameters['paths']);
        }
        $this->assertSame(["{$root}/tests/Unit/fixtures"], array_values(array_unique(array_merge(...array_values($parameters['excludePaths'])))));
        $this->assertSame([], $parameters['ignoreErrors']);
    }
}
