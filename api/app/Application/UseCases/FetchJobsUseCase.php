<?php

namespace App\Application\UseCases;

use App\Application\Contracts\FetchJobsUseCaseInterface;
use App\Domain\Repositories\FetchedJobRepositoryInterface;
use App\Domain\Services\JobBoardClientInterface;
use App\Domain\Services\JobBoardUnavailableException;
use Throwable;

class FetchJobsUseCase implements FetchJobsUseCaseInterface
{
    /**
     * 取得元ごとに残す失敗の原因の上限。全件が失敗しても、メモリとログが膨らまないようにする。
     */
    private const MAX_ERRORS = 10;

    /**
     * @var FetchedJobRepositoryInterface
     */
    private $fetchedJobRepository;

    /**
     * @var JobBoardClientInterface
     */
    private $jobBoardClient;

    public function __construct(FetchedJobRepositoryInterface $fetchedJobRepository, JobBoardClientInterface $jobBoardClient)
    {
        $this->fetchedJobRepository = $fetchedJobRepository;
        $this->jobBoardClient = $jobBoardClient;
    }

    /**
     * 設定されているすべての取得元から求人を取り込みます。
     * 1件や1つの取得元の失敗で、残りを止めません。
     * failed は保存しなかった求人の件数、errors は失敗の原因です。
     *
     * @return array<int, array{name: string, created: int, updated: int, failed: int, errors: string[]}> 取得元ごとの結果
     */
    public function fetch(): array
    {
        $results = [];

        foreach ($this->fetchedJobRepository->getSources() as $source) {
            $result = ['name' => $source['name'], 'created' => 0, 'updated' => 0, 'failed' => 0, 'errors' => []];

            try {
                $this->import($source, $result);
            } catch (JobBoardUnavailableException $e) {
                $result['errors'][] = $e->getMessage();
            } catch (Throwable $e) {
                $result['errors'][] = '取り込みに失敗しました（' . get_class($e) . '）。';
            }

            $results[] = $result;
        }

        return $results;
    }

    /**
     * @param array{name: string, type: string, endpoint: string, home_url: string} $source
     * @param array{name: string, created: int, updated: int, failed: int, errors: string[]} $result 途中で失敗しても、それまでの件数が残る
     * @return void
     * @throws JobBoardUnavailableException 取得元から取得できない場合
     */
    private function import(array $source, array &$result): void
    {
        $postings = $this->jobBoardClient->fetch($source['type'], $source['endpoint']);
        $siteId = $this->fetchedJobRepository->registerSource($source);

        foreach ($postings as $posting) {
            if ($posting === null) {
                $result['failed']++;
                continue;
            }

            try {
                $created = $this->fetchedJobRepository->save($siteId, $posting);
                $result[$created ? 'created' : 'updated']++;
            } catch (Throwable $e) {
                /** クエリの例外のメッセージには取得した本文が含まれるため、型だけを残す */
                $result['failed']++;
                if (count($result['errors']) < self::MAX_ERRORS) {
                    $result['errors'][] = "外部 ID {$posting['external_id']} を保存できませんでした（" . get_class($e) . '）。';
                }
            }
        }
    }
}
