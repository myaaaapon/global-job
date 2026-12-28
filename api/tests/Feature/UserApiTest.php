<?php

namespace Tests\Feature;

use App\Application\Contracts\UserUseCaseInterface;
use App\Domain\Entities\User;
use App\Domain\Entities\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * /api/users 配下。登録とログインは認証なしで呼べる。ほかは auth:sanctum が必要である。
 */
class UserApiTest extends TestCase
{
    use CreatesTestData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createMasters();
    }

    public function test_guest_can_register_as_free_user_with_tags(): void
    {
        $this->postJson('/api/users', $this->userInput(['tag' => [['id' => $this->master['php']->id]]]))
            ->assertOk()
            ->assertExactJson(['message' => 'Create successfully']);

        $user = User::where('email', 'new@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('new-password', $user->password));
        $this->assertDatabaseHas('user_tags', ['user_id' => $user->id, 'tag_id' => $this->master['php']->id]);
    }

    public function test_member_can_also_call_register(): void
    {
        $this->postJson('/api/users', $this->userInput(), $this->bearer($this->createMember()))->assertOk();

        $this->assertDatabaseHas('users', ['email' => 'new@example.com']);
    }

    /**
     * status_id は必須だが保存には使われない（#13）。現状の挙動を固定する。
     */
    public function test_register_ignores_requested_status(): void
    {
        $this->postJson('/api/users', $this->userInput(['status_id' => UserStatus::ADMIN]))->assertOk();

        $this->assertDatabaseHas('users', ['email' => 'new@example.com', 'status_id' => UserStatus::FREE_USER]);
    }

    public function test_register_validates_input(): void
    {
        $this->postJson('/api/users', [])
            ->assertStatus(422)
            ->assertJsonPath('message', '入力エラーが発生しました。')
            ->assertJsonValidationErrors(['name', 'email', 'password', 'status_id']);

        $this->createMember();

        $this->postJson('/api/users', $this->userInput(['name' => 'member@example.com', 'email' => 'member@example.com']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email']);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_register_rejects_unknown_or_duplicate_tags(): void
    {
        $this->postJson('/api/users', $this->userInput(['tag' => [['id' => 999]]]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tag.0.id']);

        $php = ['id' => $this->master['php']->id];
        $this->postJson('/api/users', $this->userInput(['tag' => [$php, $php]]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tag.0.id', 'tag.1.id']);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_guest_can_login_and_use_the_token(): void
    {
        $user = $this->createMember();

        $token = $this->postJson('/api/users/login', ['email' => 'member@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonStructure(['token'])
            ->json('token');

        $this->forgetAuthentication();
        $this->getJson('/api/users', ['Authorization' => "Bearer {$token}"])
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }

    public function test_login_revokes_previous_tokens(): void
    {
        $user = $this->createMember();
        $previous = $this->bearer($user);

        $this->postJson('/api/users/login', ['email' => 'member@example.com', 'password' => 'password'], $previous)
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->forgetAuthentication();
        $this->getJson('/api/users', $previous)->assertUnauthorized();
    }

    public function test_login_with_wrong_password_returns_401(): void
    {
        $this->createMember();

        $this->postJson('/api/users/login', ['email' => 'member@example.com', 'password' => 'wrong'])
            ->assertUnauthorized()
            ->assertExactJson(['User unauthorized']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_validates_input(): void
    {
        $this->postJson('/api/users/login', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_guest_cannot_call_protected_endpoints(): void
    {
        $user = $this->createMember(['php']);
        $requests = [
            ['GET', '/api/users'],
            ['PUT', '/api/users'],
            ['DELETE', '/api/users'],
            ['POST', '/api/users/logout'],
        ];

        foreach ($requests as [$method, $uri]) {
            foreach ([[], ['Authorization' => 'Bearer invalid']] as $headers) {
                $this->json($method, $uri, $this->userInput(), $headers)
                    ->assertUnauthorized()
                    ->assertExactJson(['message' => 'Unauthenticated.']);
            }
        }

        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'member@example.com', 'deleted_at' => null]);
        $this->assertDatabaseCount('user_tags', 1);
    }

    public function test_member_gets_own_profile_with_matching_jobs(): void
    {
        $user = $this->createMember(['php']);
        $match = $this->createItem(['php']);
        $this->createItem(['go']);

        $this->getJson('/api/users', $this->bearer($user))
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $user->id,
                'name' => 'member@example.com',
                'email' => 'member@example.com',
                'status' => ['id' => UserStatus::FREE_USER, 'name' => '無料ユーザー'],
                'tag' => [['id' => $this->master['php']->id, 'name' => 'PHP']],
                'match' => [$this->expectedItem($match, ['php'])],
            ]]);
    }

    /**
     * この API は認証が必須で、非会員の応答では確かめられない。
     * そのため、JobResource にない項目が落ちることで確かめる。
     */
    public function test_matching_jobs_are_built_by_job_resource(): void
    {
        $user = $this->createMember();
        $item = $this->expectedItem($this->createItem(['php']), ['php']);
        $this->mock(UserUseCaseInterface::class)
            ->shouldReceive('getUserWithMatchingItems')
            ->once()
            ->andReturn([
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'status' => ['id' => UserStatus::FREE_USER, 'name' => '無料ユーザー'],
                'tag' => [],
                'match' => [$item + ['score' => 1]],
            ]);

        $this->getJson('/api/users', $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.match', [$item]);
    }

    public function test_matching_jobs_are_limited_to_4(): void
    {
        $user = $this->createMember(['php']);
        for ($i = 0; $i < 5; $i++) {
            $this->createItem(['php']);
        }

        $this->getJson('/api/users', $this->bearer($user))->assertOk()->assertJsonCount(4, 'data.match');
    }

    public function test_member_can_update_profile_and_tags(): void
    {
        $user = $this->createMember(['php', 'go']);
        $input = $this->userInput([
            'status_id' => UserStatus::ADMIN,
            'tag' => [['id' => $this->master['go']->id], ['id' => $this->master['react']->id]],
        ]);

        $this->putJson('/api/users', $input, $this->bearer($user))
            ->assertOk()
            ->assertExactJson(['message' => 'Update successfully']);

        $user->refresh();
        $this->assertSame('new-user', $user->name);
        $this->assertSame('new@example.com', $user->email);
        $this->assertTrue(Hash::check('new-password', $user->password));
        /** status_id は必須だが更新には使われない（#13） */
        $this->assertSame(UserStatus::FREE_USER, (int) $user->status_id);
        $this->assertEqualsCanonicalizing(
            [$this->master['go']->id, $this->master['react']->id],
            $user->userTags->pluck('tag_id')->map(fn ($id) => (int) $id)->all()
        );
    }

    public function test_update_without_tags_removes_all_tags(): void
    {
        $user = $this->createMember(['php']);

        $this->putJson('/api/users', $this->userInput(), $this->bearer($user))->assertOk();

        $this->assertDatabaseCount('user_tags', 0);
    }

    public function test_update_validates_input(): void
    {
        $user = $this->createMember();
        $this->createMember([], 'other@example.com');

        $this->putJson('/api/users', $this->userInput(['name' => 'other@example.com', 'email' => 'other@example.com']), $this->bearer($user))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email']);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'member@example.com']);
    }

    public function test_update_requires_password_and_status(): void
    {
        $user = $this->createMember();

        $this->putJson('/api/users', ['name' => 'new-user', 'email' => 'new@example.com'], $this->bearer($user))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password', 'status_id']);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'member@example.com']);
    }

    public function test_update_rejects_unknown_or_duplicate_tags(): void
    {
        $user = $this->createMember(['php']);
        $headers = $this->bearer($user);

        $this->putJson('/api/users', $this->userInput(['tag' => [['id' => 999]]]), $headers)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tag.0.id']);

        $go = ['id' => $this->master['go']->id];
        $this->putJson('/api/users', $this->userInput(['tag' => [$go, $go]]), $headers)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tag.0.id', 'tag.1.id']);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'member@example.com']);
        $this->assertDatabaseHas('user_tags', ['user_id' => $user->id, 'tag_id' => $this->master['php']->id]);
        $this->assertDatabaseCount('user_tags', 1);
    }

    public function test_member_can_delete_own_account(): void
    {
        $user = $this->createMember(['php']);
        $headers = $this->bearer($user);

        $this->deleteJson('/api/users', [], $headers)
            ->assertOk()
            ->assertExactJson(['message' => 'Delete successfully']);

        $this->assertSoftDeleted('users', ['id' => $user->id]);
        $this->assertDatabaseCount('user_tags', 0);
        $this->forgetAuthentication();
        $this->getJson('/api/users', $headers)->assertUnauthorized();
    }

    public function test_logout_revokes_all_tokens_of_the_member(): void
    {
        $user = $this->createMember();
        $headers = $this->bearer($user);
        $this->bearer($user);
        $this->bearer($this->createMember([], 'other@example.com'));

        $this->postJson('/api/users/logout', [], $headers)
            ->assertOk()
            ->assertExactJson(['message' => 'Logout successfully']);

        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->forgetAuthentication();
        $this->getJson('/api/users', $headers)->assertUnauthorized();
    }

    private function userInput(array $overrides = []): array
    {
        return array_merge([
            'name' => 'new-user',
            'email' => 'new@example.com',
            'password' => 'new-password',
            'status_id' => UserStatus::FREE_USER,
        ], $overrides);
    }
}
