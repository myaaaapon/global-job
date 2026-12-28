<?php

namespace App\Application\Contracts;

/**
 * 取得元から求人を取り込むユースケースのインターフェース
 */
interface FetchJobsUseCaseInterface
{
    /**
     * @return array<int, array{name: string, created: int, updated: int, failed: int, errors: string[]}> 取得元ごとの結果
     */
    public function fetch(): array;
}
