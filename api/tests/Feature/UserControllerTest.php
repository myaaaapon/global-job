<?php

namespace Tests\Feature;

use App\Application\Contracts\UserUseCaseInterface;
use App\Domain\Entities\User;
use App\Domain\Entities\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * UserController のメソッドと同じ名前のテストを1つずつ置く。
 *
 * 登録とログインは認証なしで呼べる。ほかは auth:sanctum が必要である。
 */
class UserControllerTest extends TestCase
{
    use CreatesTestData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createMasters();
    }

    /** @test */
    public function login(): void
    {
        $this->assertValidationErrors(['email', 'password'], $this->send('POST', '/api/users/login'), 'ログインの必須項目');

        $user = $this->createMember();
        $credentials = ['email' => 'member@example.com', 'password' => 'password'];

        $this->assertResponse(401, 'User unauthorized', $this->send('POST', '/api/users/login', [], ['password' => 'wrong'] + $credentials), '誤ったパスワードは401');
        $this->assertSame(0, DB::table('personal_access_tokens')->count(), 'ログインに失敗したらトークンを発行しない');
        /** ログインで発行したもの以外のトークンも失効することを確かめるために、先に作る */
        $issued = $this->bearer($user);

        $response = $this->send('POST', '/api/users/login', [], $credentials);
        $this->assertStatusCode(200, $response, '非会員はログインできる');
        $this->assertNotEmpty($response->json('token'), 'ログインでトークンを返す');
        $previous = ['Authorization' => 'Bearer ' . $response->json('token')];

        $response = $this->send('GET', '/api/users', $previous);
        $this->assertStatusCode(200, $response, '発行したトークンで認証できる');
        $this->assertSame($user->id, $response->json('data.id'), '発行したトークンは本人のもの');

        $this->assertStatusCode(200, $this->send('POST', '/api/users/login', $previous, $credentials), 'ログイン済みでも再ログインできる');
        $this->assertSame(1, DB::table('personal_access_tokens')->count(), '再ログインでトークンは1件のまま');
        $this->assertStatusCode(401, $this->send('GET', '/api/users', $previous), '再ログインで以前のトークンは失効する');
        $this->assertStatusCode(401, $this->send('GET', '/api/users', $issued), '再ログインでログイン以外で発行したトークンも失効する');
    }

    /** @test */
    public function logout(): void
    {
        $user = $this->createMember(['php']);
        $this->assertGuestIsRejected('POST', '/api/users/logout', $user);

        $headers = $this->bearer($user);
        $this->bearer($user);
        $this->bearer($this->createMember([], 'other@example.com'));

        $this->assertResponse(200, ['message' => 'Logout successfully'], $this->send('POST', '/api/users/logout', $headers), '会員はログアウトできる');
        $this->assertSame(1, DB::table('personal_access_tokens')->count(), '本人のトークンをすべて消し、他人の分は残す');
        $this->assertStatusCode(401, $this->send('GET', '/api/users', $headers), 'ログアウト後のトークンは使えない');
    }

    /** @test */
    public function store(): void
    {
        $response = $this->send('POST', '/api/users');
        $this->assertValidationErrors(['name', 'email', 'password', 'status_id'], $response, '登録の必須項目');
        $this->assertSame('入力エラーが発生しました。', $response->json('message'), '入力エラーのメッセージ');

        $php = ['id' => $this->master['php']->id];
        $this->assertValidationErrors(['tag.0.id'], $this->send('POST', '/api/users', [], $this->userInput(['tag' => [['id' => 999]]])), '存在しないタグで登録できない');
        $this->assertValidationErrors(['tag.0.id', 'tag.1.id'], $this->send('POST', '/api/users', [], $this->userInput(['tag' => [$php, $php]])), '重複したタグで登録できない');
        $this->assertSame(0, DB::table('users')->count(), '入力エラーでは登録しない');

        $input = $this->userInput(['status_id' => UserStatus::ADMIN, 'tag' => [$php]]);
        $this->assertResponse(200, ['message' => 'Create successfully'], $this->send('POST', '/api/users', [], $input), '非会員は登録できる');
        $user = User::where('email', 'new@example.com')->first();
        $this->assertNotNull($user, '登録した利用者が保存される');
        $this->assertTrue(Hash::check('new-password', $user->password), 'パスワードはハッシュにして保存する');
        /** status_id は必須だが保存には使われない（#13） */
        $this->assertSame(UserStatus::FREE_USER, (int) $user->status_id, '指定した区分を使わず無料ユーザーで登録する');
        $this->assertSame([$this->master['php']->id], $this->tagIds($user), '指定したタグを保存する');

        $member = $this->createMember();
        $duplicated = $this->userInput(['name' => 'member@example.com', 'email' => 'member@example.com']);
        $this->assertValidationErrors(['name', 'email'], $this->send('POST', '/api/users', [], $duplicated), '使用中の名前とメールアドレスで登録できない');
        $this->assertSame(2, DB::table('users')->count(), '重複した入力では登録しない');

        $untagged = $this->userInput(['name' => 'untagged', 'email' => 'untagged@example.com', 'status_id' => UserStatus::ADMIN]);
        $this->assertStatusCode(200, $this->send('POST', '/api/users', [], $untagged), '非会員はタグなしで登録できる');
        $this->assertSame(UserStatus::FREE_USER, (int) User::where('email', 'untagged@example.com')->value('status_id'), 'タグなしでも指定した区分を使わない');

        $another = $this->userInput(['name' => 'another', 'email' => 'another@example.com']);
        $this->assertStatusCode(200, $this->send('POST', '/api/users', $this->bearer($member), $another), '会員も登録を呼べる');
        $this->assertTrue(User::where('email', 'another@example.com')->exists(), '会員が登録した利用者が保存される');
    }

    /** @test */
    public function show(): void
    {
        $user = $this->createMember(['php']);
        $this->assertGuestIsRejected('GET', '/api/users', $user);

        $headers = $this->bearer($user);
        $match = $this->expectedItem($this->createItem(['php']), ['php']);
        $this->createItem(['go']);
        $profile = [
            'id' => $user->id,
            'name' => 'member@example.com',
            'email' => 'member@example.com',
            'status' => ['id' => UserStatus::FREE_USER, 'name' => '無料ユーザー'],
            'tag' => [['id' => $this->master['php']->id, 'name' => 'PHP']],
            'match' => [$match],
        ];

        $this->assertResponse(200, ['data' => $profile], $this->send('GET', '/api/users', $headers), '本人の情報と、タグが一致する求人を返す');

        for ($i = 0; $i < 4; $i++) {
            $this->createItem(['php']);
        }

        $response = $this->send('GET', '/api/users', $headers);
        $this->assertStatusCode(200, $response, '一致する求人が5件ある情報を取得できる');
        $this->assertCount(4, $response->json('data.match'), '一致する求人は4件まで');

        /**
         * 認証が必須のため非会員の応答では確かめられず、JobResource にない項目が落ちることで確かめる。
         * ルートはコントローラを使い回すため、捨ててからユースケースを差し替える。
         */
        foreach (Route::getRoutes() as $route) {
            $route->flushController();
        }
        $this->mock(UserUseCaseInterface::class)
            ->shouldReceive('getUserWithMatchingItems')
            ->once()
            ->andReturn(['match' => [$match + ['score' => 1]]] + $profile);

        $response = $this->send('GET', '/api/users', $headers);
        $this->assertStatusCode(200, $response, '差し替えた内容を取得できる');
        $this->assertSameJson([$match], $response->json('data.match'), '一致する求人は JobResource で組み立てる');
    }

    /** @test */
    public function update(): void
    {
        $user = $this->createMember(['php', 'go']);
        $this->createMember([], 'other@example.com');
        $this->assertGuestIsRejected('PUT', '/api/users', $user);

        $headers = $this->bearer($user);
        $react = ['id' => $this->master['react']->id];
        $invalid = [
            ['使用中の名前とメールアドレスに変更できない', $this->userInput(['name' => 'other@example.com', 'email' => 'other@example.com']), ['name', 'email']],
            ['更新にはパスワードと区分が必須', ['name' => 'new-user', 'email' => 'new@example.com'], ['password', 'status_id']],
            ['存在しないタグに更新できない', $this->userInput(['tag' => [['id' => 999]]]), ['tag.0.id']],
            ['重複したタグに更新できない', $this->userInput(['tag' => [$react, $react]]), ['tag.0.id', 'tag.1.id']],
        ];

        foreach ($invalid as [$condition, $input, $keys]) {
            $this->assertValidationErrors($keys, $this->send('PUT', '/api/users', $headers, $input), $condition);
        }

        $this->assertSame('member@example.com', $user->fresh()->email, '入力エラーでは利用者を更新しない');
        $this->assertEqualsCanonicalizing([$this->master['php']->id, $this->master['go']->id], $this->tagIds($user), '入力エラーではタグを変えない');

        $input = $this->userInput([
            'status_id' => UserStatus::ADMIN,
            'tag' => [['id' => $this->master['go']->id], $react],
        ]);
        $this->assertResponse(200, ['message' => 'Update successfully'], $this->send('PUT', '/api/users', $headers, $input), '会員は更新できる');
        $user->refresh();
        $this->assertSame('new-user', $user->name, '名前を更新する');
        $this->assertSame('new@example.com', $user->email, 'メールアドレスを更新する');
        $this->assertTrue(Hash::check('new-password', $user->password), '更新したパスワードはハッシュにして保存する');
        /** status_id は必須だが更新には使われない（#13） */
        $this->assertSame(UserStatus::FREE_USER, (int) $user->status_id, '指定した区分に変更しない');
        $this->assertEqualsCanonicalizing([$this->master['go']->id, $react['id']], $this->tagIds($user), 'タグを指定した内容に置き換える');

        $this->assertStatusCode(200, $this->send('PUT', '/api/users', $headers, $this->userInput()), 'タグを指定せず、自分の名前とメールアドレスのまま更新できる');
        $this->assertSame([], $this->tagIds($user), 'タグを指定しなければすべて外す');
    }

    /** @test */
    public function destroy(): void
    {
        $user = $this->createMember(['php']);
        $this->assertGuestIsRejected('DELETE', '/api/users', $user);

        $headers = $this->bearer($user);
        $this->assertResponse(200, ['message' => 'Delete successfully'], $this->send('DELETE', '/api/users', $headers), '会員は退会できる');
        $row = DB::table('users')->where('id', $user->id)->first();
        $this->assertNotNull($row, '利用者の行は残す');
        $this->assertNotNull($row->deleted_at, '利用者は論理削除する');
        $this->assertSame([], $this->tagIds($user), '退会でタグを消す');
        $this->assertStatusCode(401, $this->send('GET', '/api/users', $headers), '退会後のトークンは使えない');
    }

    /**
     * 認証がない場合と無効なトークンの場合に401を返し、利用者とタグを変えないことを確かめる。
     */
    private function assertGuestIsRejected(string $method, string $uri, User $user): void
    {
        $before = [$user->email, $this->tagIds($user)];

        foreach (['認証なし' => [], '無効なトークン' => ['Authorization' => 'Bearer invalid']] as $case => $headers) {
            $response = $this->send($method, $uri, $headers, $this->userInput());
            $this->assertResponse(401, ['message' => 'Unauthenticated.'], $response, "{$case}では {$method} {$uri} を呼べない");
        }

        $current = User::find($user->id);
        $this->assertNotNull($current, "{$method} {$uri} の拒否後も利用者は残る");
        $this->assertSame($before, [$current->email, $this->tagIds($current)], "{$method} {$uri} の拒否後も内容は変わらない");
    }

    private function tagIds(User $user): array
    {
        return DB::table('user_tags')->where('user_id', $user->id)->orderBy('tag_id')->pluck('tag_id')->map(fn ($id) => (int) $id)->all();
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
