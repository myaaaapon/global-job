<?php

namespace App\Domain\Services;

/**
 * 公開されている求人 API から、求人を取得するクライアントのインターフェース
 */
interface JobBoardClientInterface
{
    /**
     * @param string $type 取得元の種別
     * @param string $endpoint 取得元の URL
     * @return array<int, array{external_id: string, url: string, content: string, raw_payload: string}|null>
     *     保存できる形でない求人は null
     * @throws JobBoardUnavailableException 許可していない URL の場合と、取得できない場合
     */
    public function fetch(string $type, string $endpoint): array;
}
