<?php

namespace App\Application\Contracts;

use App\Domain\Services\TranslatorUnavailableException;

interface TranslateJobsUseCaseInterface
{
    /**
     * 未翻訳の求人を翻訳して保存します。
     *
     * @param int $limit 1回に翻訳する件数の上限
     * @return array 件数を ['translated' => int, 'failed' => int] の形で返します。
     * @throws TranslatorUnavailableException 翻訳サービスを呼び出せない場合。それまでに保存した分は残ります。
     */
    public function translate(int $limit): array;
}
