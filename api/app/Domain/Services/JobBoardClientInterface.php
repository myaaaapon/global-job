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
     * @return iterable 求人を1件ずつ返す。保存できる形でない求人は null。
     *     要素は array{external_id: string, url: string, content: string, raw_payload: string}|null
     * @throws JobBoardUnavailableException 許可していない URL の場合と、取得できない場合。
     *     応答が途中で壊れている場合は、読み進めた所で投げる
     */
    public function fetch(string $type, string $endpoint): iterable;
}
