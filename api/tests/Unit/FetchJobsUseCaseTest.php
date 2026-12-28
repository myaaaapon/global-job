<?php

namespace Tests\Unit;

use App\Application\UseCases\FetchJobsUseCase;
use App\Domain\Repositories\FetchedJobRepositoryInterface;
use App\Domain\Services\JobBoardClientInterface;
use App\Domain\Services\JobBoardUnavailableException;
use Mockery;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class FetchJobsUseCaseTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_counts_results_for_each_source_and_continues_after_failures(): void
    {
        $sources = [
            ['name' => 'down', 'type' => 'lever', 'endpoint' => 'https://api.lever.co/down', 'home_url' => 'https://example.com/'],
            ['name' => 'up', 'type' => 'lever', 'endpoint' => 'https://api.lever.co/up', 'home_url' => 'https://example.com/'],
        ];
        $posting = fn (string $id) => ['external_id' => $id, 'url' => 'https://example.com/', 'content' => '', 'raw_payload' => '{}'];

        $repository = Mockery::mock(FetchedJobRepositoryInterface::class);
        $repository->shouldReceive('getSources')->andReturn($sources);
        $repository->shouldReceive('registerSource')->once()->with($sources[1])->andReturn(7);
        $repository->shouldReceive('save')->with(7, $posting('new'))->andReturn(true);
        $repository->shouldReceive('save')->with(7, $posting('broken'))->andThrow(new RuntimeException('detail'));
        $repository->shouldReceive('save')->with(7, $posting('known'))->andReturn(false);

        $client = Mockery::mock(JobBoardClientInterface::class);
        $client->shouldReceive('fetch')->with('lever', 'https://api.lever.co/down')
            ->andThrow(new JobBoardUnavailableException('unavailable'));
        $client->shouldReceive('fetch')->with('lever', 'https://api.lever.co/up')
            ->andReturn([$posting('new'), null, $posting('broken'), $posting('known')]);

        $results = (new FetchJobsUseCase($repository, $client))->fetch();

        $this->assertSame(['name' => 'down', 'created' => 0, 'updated' => 0, 'failed' => 0, 'errors' => ['unavailable']], $results[0]);
        $this->assertSame(1, $results[1]['created']);
        $this->assertSame(1, $results[1]['updated']);
        $this->assertSame(2, $results[1]['failed']);
        $this->assertSame(['外部 ID broken を保存できませんでした（RuntimeException）。'], $results[1]['errors']);
    }
}
