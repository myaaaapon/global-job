<?php

namespace App\Console\Commands;

use App\Application\Contracts\TranslateJobsUseCaseInterface;
use App\Domain\Services\TranslatorUnavailableException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * 翻訳ジョブを実行するクラス
 */
class TranslateJobs extends Command
{
    /**
     * コンソールコマンドのシグネチャ
     *
     * @var string
     */
    protected $signature = 'batch:translate {--limit=10 : 1回に翻訳する件数の上限}';

    /**
     * コンソールコマンドの説明
     *
     * @var string
     */
    protected $description = '未翻訳の求人を ChatGPT で翻訳し、items テーブルに保存します。';

    /**
     * コマンドの実行
     * スケジューラから実行すると画面の出力は残らないため、失敗はログにも書きます。
     *
     * @param TranslateJobsUseCaseInterface $useCase
     * @return int 終了コード
     */
    public function handle(TranslateJobsUseCaseInterface $useCase): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($limit === false) {
            $this->error('--limit には 1 以上の整数を指定してください。');

            return self::FAILURE;
        }

        $this->info('翻訳を開始します。');

        try {
            $result = $useCase->translate($limit);
        } catch (TranslatorUnavailableException $e) {
            Log::error('batch:translate を中断しました。' . $e->getMessage());
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($result['failed'] > 0) {
            Log::warning("batch:translate で翻訳できない求人がありました（{$result['failed']} 件）。html_tags.translation_failed_at を確認してください。");
        }

        $this->info("翻訳が完了しました。成功 {$result['translated']} 件、失敗 {$result['failed']} 件。");

        return self::SUCCESS;
    }
}
