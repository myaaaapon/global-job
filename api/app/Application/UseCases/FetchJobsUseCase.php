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
                $postings = $this->jobBoardClient->fetch($source['type'], $source['endpoint']);
            } catch (JobBoardUnavailableException $e) {
                $result['errors'][] = $e->getMessage();
                $results[] = $result;
                continue;
            }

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
                    $result['errors'][] = "外部 ID {$posting['external_id']} を保存できませんでした（" . get_class($e) . '）。';
                }
            }

            $results[] = $result;
        }

        return $results;
    }
}
