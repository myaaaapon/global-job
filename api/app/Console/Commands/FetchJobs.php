<?php

namespace App\Console\Commands;

use App\Application\Contracts\FetchJobsUseCaseInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * 求人の取り込みを実行するクラス
 */
class FetchJobs extends Command
{
    /**
     * コンソールコマンドのシグネチャ
     *
     * @var string
     */
    protected $signature = 'batch:fetch-jobs';

    /**
     * コンソールコマンドの説明
     *
     * @var string
     */
    protected $description = '取得元の公開 API から求人を取得し、jobs テーブルに保存します。';

    /**
     * コマンドの実行
     *
     * @param FetchJobsUseCaseInterface $useCase
     * @return int 取得元か求人の保存で失敗があれば、失敗の終了コード
     */
    public function handle(FetchJobsUseCaseInterface $useCase): int
    {
        $exitCode = self::SUCCESS;

        foreach ($useCase->fetch() as $result) {
            $this->info("{$result['name']}: 追加 {$result['created']} 件、更新 {$result['updated']} 件、失敗 {$result['failed']} 件。");

            foreach ($result['errors'] as $error) {
                Log::error("batch:fetch-jobs {$result['name']}: {$error}");
                $this->error($error);
                $exitCode = self::FAILURE;
            }

            if ($result['failed'] > 0) {
                Log::warning("batch:fetch-jobs で保存できない求人がありました（{$result['name']}、{$result['failed']} 件）。");
            }
        }

        return $exitCode;
    }
}
