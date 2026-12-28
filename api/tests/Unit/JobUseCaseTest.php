<?php

namespace Tests\Unit;

use App\Application\UseCases\JobUseCase;
use App\Domain\Repositories\JobRepositoryInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

/**
 * JobUseCase はリポジトリへの素通しである。引数、戻り値、例外が変わらないことを固定する。
 */
class JobUseCaseTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private $repository;

    private JobUseCase $useCase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = Mockery::mock(JobRepositoryInterface::class);
        $this->useCase = new JobUseCase($this->repository);
    }

    public function test_get_all_jobs_by_search_passes_conditions_and_returns_paginator(): void
    {
        $paginator = new LengthAwarePaginator([], 0, 30);
        $this->repository->shouldReceive('getAllJobsBySearch')
            ->once()
            ->with(1, 2, 3, [4, 5], 30)
            ->andReturn($paginator);

        $this->assertSame($paginator, $this->useCase->getAllJobsBySearch(1, 2, 3, [4, 5], 30));
    }

    public function test_get_all_jobs_by_search_passes_nulls_without_defaults(): void
    {
        $paginator = new LengthAwarePaginator([], 0, 10);
        $this->repository->shouldReceive('getAllJobsBySearch')
            ->once()
            ->with(null, null, null, null, null)
            ->andReturn($paginator);

        $this->assertSame($paginator, $this->useCase->getAllJobsBySearch(null, null, null, null, null));
    }

    public function test_get_job_by_id_returns_repository_result(): void
    {
        $job = ['id' => 7, 'title' => 'title'];
        $this->repository->shouldReceive('getJobById')->once()->with(7)->andReturn($job);

        $this->assertSame($job, $this->useCase->getJobById(7));
    }

    public function test_get_job_by_id_does_not_catch_not_found(): void
    {
        $this->repository->shouldReceive('getJobById')->once()->with(7)->andThrow(new ModelNotFoundException());

        $this->expectException(ModelNotFoundException::class);

        $this->useCase->getJobById(7);
    }
}
