<?php

namespace Tests\Feature;

use App\Actions\User\StoreAction;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * アクションに渡した入力の保存内容を確かめる。
 */
class StoreActionTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    public function test_create_user_saves_input_except_status(): void
    {
        $this->createFixtures();
        $tagIds = [$this->fixtures['php']->id, $this->fixtures['go']->id];

        $this->app->make(StoreAction::class)([
            'name' => 'name',
            'email' => 'a@example.com',
            'password' => 'secret',
            'status' => UserStatus::Admin->value,
            'tags' => array_map(fn (int $id) => ['id' => $id], $tagIds),
        ]);

        $user = User::sole();
        $this->assertSame('name', $user->name);
        $this->assertSame(UserStatus::Free, $user->status);
        $this->assertSame('a@example.com', $user->email);
        $this->assertTrue(Hash::check('secret', $user->password));
        $this->assertEqualsCanonicalizing($tagIds, $user->tags->modelKeys());
    }
}
