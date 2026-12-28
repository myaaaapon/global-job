<?php

namespace App\Infrastructure\Repositories;

use App\Domain\Entities\Job;
use App\Domain\Entities\Site;
use App\Domain\Repositories\FetchedJobRepositoryInterface;

class FetchedJobRepository implements FetchedJobRepositoryInterface
{
    /**
     * @return array<int, array{name: string, type: string, endpoint: string, home_url: string}> 設定されている取得元
     */
    public function getSources(): array
    {
        return config('job_sources.sources', []);
    }

    /**
     * 取得元をサイトとして登録します。同じ名前のサイトがある場合は、それを使います。
     *
     * @param array{name: string, type: string, endpoint: string, home_url: string} $source
     * @return int サイトの ID
     */
    public function registerSource(array $source): int
    {
        return Site::firstOrCreate(['name' => $source['name']], ['home_url' => $source['home_url']])->id;
    }

    /**
     * サイトと外部 ID が同じ求人がある場合は、追加せずに内容を更新します。
     * 実行が重なった場合の重複は、テーブルの一意制約で防ぎます。
     *
     * @param int $siteId
     * @param array{external_id: string, url: string, content: string, raw_payload: string} $posting
     * @return bool 新しく追加した場合は true
     */
    public function save(int $siteId, array $posting): bool
    {
        return Job::updateOrCreate(
            ['site_id' => $siteId, 'external_id' => $posting['external_id']],
            [
                'url' => $posting['url'],
                'content' => $posting['content'],
                'raw_payload' => $posting['raw_payload'],
                'last_seen_at' => now(),
            ]
        )->wasRecentlyCreated;
    }
}
