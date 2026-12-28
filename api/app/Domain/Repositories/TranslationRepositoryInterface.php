<?php

namespace App\Domain\Repositories;

interface TranslationRepositoryInterface
{
    /**
     * まだ翻訳していない HTML タグを、古い順に取得します。
     * アイテムがなく、翻訳の失敗も記録されていないものが対象です。
     *
     * @param int $limit 取得する件数の上限
     * @return iterable HtmlTag の一覧。job を読み込み済み
     */
    public function getUntranslated(int $limit): iterable;

    /**
     * 翻訳結果を保存します。会社、区分、タグ、アイテムを1つのトランザクションで書き込みます。
     * 対象にアイテムがすでにある場合は何もしません。
     *
     * @param int $htmlTagId
     * @param array $translation 検証済みの翻訳結果
     * @return void
     */
    public function save(int $htmlTagId, array $translation): void;

    /**
     * 翻訳できなかったことを理由とともに記録し、次回以降の対象から外します。
     *
     * @param int $htmlTagId
     * @param string $reason 失敗の理由を表す識別子
     * @return void
     */
    public function markFailed(int $htmlTagId, string $reason): void;

    /**
     * 原文に不審な内容を検知したことを記録します。
     *
     * @param int $htmlTagId
     * @param string $reason instruction_override か invisible_characters
     * @return void
     */
    public function recordSuspiciousInput(int $htmlTagId, string $reason): void;

    /**
     * 会社が登録されているかを返します。
     *
     * @param string $name 会社名
     * @return bool
     */
    public function companyExists(string $name): bool;
}
