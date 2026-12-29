<?php

namespace App\Console\Commands;

use App\Actions\Job\TranslateAction;
use App\Services\TranslatorUnavailableException;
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
    protected $description = '未翻訳の求人を ChatGPT で翻訳し、job_postings テーブルに保存します。';

    /**
     * コマンドの実行
     * スケジューラから実行すると画面の出力は残らないため、失敗はログにも書きます。
     *
     * @param TranslateAction $translate
     * @return int 終了コード
     */
    public function handle(TranslateAction $translate): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($limit === false) {
            $this->error('--limit には 1 以上の整数を指定してください。');

            return self::FAILURE;
        }

        $this->info('翻訳を開始します。');

        try {
            $result = $translate($limit);
        } catch (TranslatorUnavailableException $e) {
            Log::error('batch:translate を中断しました。' . $e->getMessage());
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($result['failed'] > 0) {
            Log::warning("batch:translate で翻訳できない求人がありました（{$result['failed']} 件）。fetched_jobs.translation_failed_at を確認してください。");
        }

        if ($result['rejected_categories'] > 0 || $result['rejected_tags'] > 0) {
            Log::warning("batch:translate で翻訳結果の一部を採用しませんでした（職種 {$result['rejected_categories']} 件、タグ {$result['rejected_tags']} 件）。");
        }

        $this->info("翻訳が完了しました。成功 {$result['translated']} 件、失敗 {$result['failed']} 件。");

        return self::SUCCESS;
    }
}
