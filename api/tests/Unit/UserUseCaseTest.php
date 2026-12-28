<?php

namespace Tests\Unit;

use App\Application\UseCases\UserUseCase;
use App\Domain\Entities\UserStatus;
use App\Domain\Repositories\UserRepositoryInterface;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

/**
 * UserUseCase はリポジトリへの素通しである。引数と戻り値が変わらないことを固定する。
 */
class UserUseCaseTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private $repository;

    private UserUseCase $useCase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = Mockery::mock(UserRepositoryInterface::class);
        $this->useCase = new UserUseCase($this->repository);
    }

    public function test_login_returns_token_from_repository(): void
    {
        $this->repository->shouldReceive('login')->once()->with('a@example.com', 'secret')->andReturn('token');

        $this->assertSame('token', $this->useCase->login('a@example.com', 'secret'));
    }

    public function test_login_returns_null_on_failure(): void
    {
        $this->repository->shouldReceive('login')->once()->with('a@example.com', 'wrong')->andReturn(null);

        $this->assertNull($this->useCase->login('a@example.com', 'wrong'));
    }

    public function test_logout_delegates_to_repository(): void
    {
        $this->repository->shouldReceive('logout')->once()->withNoArgs();

        $this->useCase->logout();
    }

    public function test_create_user_passes_arguments(): void
    {
        $this->repository->shouldReceive('createUser')->once()->with('name', 'a@example.com', 'secret', [1, 2]);

        $this->useCase->createUser('name', 'a@example.com', 'secret', [1, 2]);
    }

    public function test_get_user_with_matching_items_returns_repository_result(): void
    {
        $user = ['id' => 1, 'match' => []];
        $this->repository->shouldReceive('getUserWithMatchingItems')->once()->withNoArgs()->andReturn($user);

        $this->assertSame($user, $this->useCase->getUserWithMatchingItems());
    }

    public function test_update_user_passes_arguments(): void
    {
        $this->repository->shouldReceive('updateUser')->once()->with('name', 'a@example.com', 'secret', [3]);

        $this->useCase->updateUser('name', 'a@example.com', 'secret', [3]);
    }

    public function test_delete_user_delegates_to_repository(): void
    {
        $this->repository->shouldReceive('deleteUser')->once()->withNoArgs();

        $this->useCase->deleteUser();
    }

    public function test_get_status_by_user_id_returns_repository_result(): void
    {
        $status = new UserStatus();
        $this->repository->shouldReceive('getStatusByUserId')->once()->with(1)->andReturn($status);

        $this->assertSame($status, $this->useCase->getStatusByUserId(1));
    }

    public function test_get_user_tags_by_user_id_returns_repository_result(): void
    {
        $tags = [['id' => 1, 'name' => 'PHP']];
        $this->repository->shouldReceive('getUserTagsByUserId')->once()->with(1)->andReturn($tags);

        $this->assertSame($tags, $this->useCase->getUserTagsByUserId(1));
    }
}
