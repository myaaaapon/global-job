<?php

namespace App\Domain\Repositories;

/**
 * 取得元の設定と、取得した求人の保存を扱うリポジトリのインターフェース
 */
interface FetchedJobRepositoryInterface
{
    /**
     * @return array<int, array{name: string, type: string, endpoint: string, home_url: string}> 設定されている取得元
     */
    public function getSources(): array;

    /**
     * 取得元をサイトとして登録します。同じ名前のサイトがある場合は、それを使います。
     *
     * @param array{name: string, type: string, endpoint: string, home_url: string} $source
     * @return int サイトの ID
     */
    public function registerSource(array $source): int;

    /**
     * サイトと外部 ID が同じ求人がある場合は、追加せずに内容を更新します。
     *
     * @param int $siteId
     * @param array{external_id: string, url: string, content: string, raw_payload: string} $posting
     * @return bool 新しく追加した場合は true
     */
    public function save(int $siteId, array $posting): bool;
}
