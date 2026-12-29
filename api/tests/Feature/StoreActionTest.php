<?php

namespace Tests\Feature;

use App\Actions\User\StoreAction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * UserControllerTest は保存した名前を確かめないため、引数がそのまま保存されることをここで固定する。
 */
class StoreActionTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    public function test_create_user_passes_arguments(): void
    {
        $this->createFixtures();
        $tagIds = [$this->fixtures['php']->id, $this->fixtures['go']->id];

        $this->app->make(StoreAction::class)('name', 'a@example.com', 'secret', $tagIds);

        $user = User::sole();
        $this->assertSame('name', $user->name);
        $this->assertSame('a@example.com', $user->email);
        $this->assertTrue(Hash::check('secret', $user->password));
        $this->assertEqualsCanonicalizing($tagIds, $user->tags->modelKeys());
    }
}
