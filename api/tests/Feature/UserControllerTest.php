<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * UserController のメソッドと同じ名前のテストを1つずつ置く。
 *
 * 登録とログインは認証なしで呼べる。ほかは auth:sanctum が必要である。
 */
class UserControllerTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createFixtures();
    }

    #[Test]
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

    #[Test]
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

    #[Test]
    public function store(): void
    {
        $response = $this->send('POST', '/api/users');
        $this->assertValidationErrors(['name', 'email', 'password', 'status'], $response, '登録の必須項目');
        $this->assertSame('入力エラーが発生しました。', $response->json('message'), '入力エラーのメッセージ');

        $php = ['id' => $this->fixtures['php']->id];
        $this->assertValidationErrors(['tag.0.id'], $this->send('POST', '/api/users', [], $this->userInput(['tag' => [['id' => 999]]])), '存在しないタグで登録できない');
        $this->assertValidationErrors(['tag.0.id', 'tag.1.id'], $this->send('POST', '/api/users', [], $this->userInput(['tag' => [$php, $php]])), '重複したタグで登録できない');
        $this->assertValidationErrors(['tag.0', 'tag.0.id'], $this->send('POST', '/api/users', [], $this->userInput(['tag' => [['name' => 'x']]])), 'id 以外のキーのタグで登録できない');
        $this->assertValidationErrors(['tag.0'], $this->send('POST', '/api/users', [], $this->userInput(['tag' => [$php + ['name' => 'x']]])), '知らないキーを含むタグで登録できない');
        $this->assertSame(0, DB::table('users')->count(), '入力エラーでは登録しない');

        $go = ['id' => $this->fixtures['go']->id];
        $input = $this->userInput(['status' => UserStatus::Admin->value, 'tag' => [$php, $go]]);
        $this->assertResponse(200, ['message' => 'Create successfully'], $this->send('POST', '/api/users', [], $input), '非会員は登録できる');
        $user = User::where('email', 'new@example.com')->first();
        $this->assertNotNull($user, '登録した利用者が保存される');
        $this->assertSame('new-user', $user->name, '指定した名前を保存する');
        $this->assertTrue(Hash::check('new-password', $user->password), 'パスワードはハッシュにして保存する');
        /** status は必須だが保存には使われない（#13） */
        $this->assertSame(UserStatus::Free, $user->status, '指定した区分を使わず無料ユーザーで登録する');
        $this->assertSame([$php['id'], $go['id']], $this->tagIds($user), '指定したタグをすべて保存する');

        $member = $this->createMember();
        $duplicated = $this->userInput(['name' => 'member@example.com', 'email' => 'member@example.com']);
        $this->assertValidationErrors(['email'], $this->send('POST', '/api/users', [], $duplicated), '使用中のメールアドレスで登録できない');
        $this->assertSame(2, DB::table('users')->count(), '重複した入力では登録しない');

        $namesake = $this->userInput(['name' => 'member@example.com', 'email' => 'namesake@example.com']);
        $this->assertStatusCode(200, $this->send('POST', '/api/users', [], $namesake), '同じ表示名の利用者を登録できる');

        $untagged = $this->userInput(['name' => 'untagged', 'email' => 'untagged@example.com', 'status' => UserStatus::Admin->value]);
        $this->assertStatusCode(200, $this->send('POST', '/api/users', [], $untagged), '非会員はタグなしで登録できる');
        $this->assertSame(UserStatus::Free, User::where('email', 'untagged@example.com')->first()->status, 'タグなしでも指定した区分を使わない');

        $another = $this->userInput(['name' => 'another', 'email' => 'another@example.com']);
        $this->assertStatusCode(200, $this->send('POST', '/api/users', $this->bearer($member), $another), '会員も登録を呼べる');
        $this->assertTrue(User::where('email', 'another@example.com')->exists(), '会員が登録した利用者が保存される');
    }

    #[Test]
    public function show(): void
    {
        $user = $this->createMember(['php']);
        $this->assertGuestIsRejected('GET', '/api/users', $user);

        $headers = $this->bearer($user);
        /**
         * 認証が必須のため非会員の応答では確かめられず、JobResource にない項目が落ちることで確かめる。
         * job_import_id は JobPosting の列だが、JobResource は返さない。
         */
        $match = $this->expectedPosting($this->createPosting(['php']), ['php']);
        $this->createPosting(['go']);
        $profile = [
            'id' => $user->id,
            'name' => 'member@example.com',
            'email' => 'member@example.com',
            'status' => ['id' => UserStatus::Free->value, 'name' => '無料ユーザー'],
            'tag' => [['id' => $this->fixtures['php']->id, 'name' => 'PHP']],
            'match' => [$match],
        ];

        $this->assertResponse(200, ['data' => $profile], $this->send('GET', '/api/users', $headers), '本人の情報と、タグが一致する求人を返す');

        for ($i = 0; $i < 4; $i++) {
            $this->createPosting(['php']);
        }

        $response = $this->send('GET', '/api/users', $headers);
        $this->assertStatusCode(200, $response, '一致する求人が5件ある情報を取得できる');
        $this->assertCount(4, $response->json('data.match'), '一致する求人は4件まで');
    }

    #[Test]
    public function update(): void
    {
        $user = $this->createMember(['php', 'go']);
        $this->createMember([], 'other@example.com');
        $this->assertGuestIsRejected('PUT', '/api/users', $user);

        $headers = $this->bearer($user);
        $react = ['id' => $this->fixtures['react']->id];
        $invalid = [
            ['使用中のメールアドレスに変更できない', $this->userInput(['name' => 'other@example.com', 'email' => 'other@example.com']), ['email']],
            ['更新にはパスワードと区分が必須', ['name' => 'new-user', 'email' => 'new@example.com'], ['password', 'status']],
            ['存在しないタグに更新できない', $this->userInput(['tag' => [['id' => 999]]]), ['tag.0.id']],
            ['重複したタグに更新できない', $this->userInput(['tag' => [$react, $react]]), ['tag.0.id', 'tag.1.id']],
            ['id 以外のキーのタグに更新できない', $this->userInput(['tag' => [['name' => 'x']]]), ['tag.0', 'tag.0.id']],
            ['知らないキーを含むタグに更新できない', $this->userInput(['tag' => [$react + ['name' => 'x']]]), ['tag.0']],
        ];

        foreach ($invalid as [$condition, $input, $keys]) {
            $this->assertValidationErrors($keys, $this->send('PUT', '/api/users', $headers, $input), $condition);
        }

        $this->assertSame('member@example.com', $user->fresh()->email, '入力エラーでは利用者を更新しない');
        $this->assertEqualsCanonicalizing([$this->fixtures['php']->id, $this->fixtures['go']->id], $this->tagIds($user), '入力エラーではタグを変えない');

        $input = $this->userInput([
            'status' => UserStatus::Admin->value,
            'tag' => [['id' => $this->fixtures['go']->id], $react],
        ]);
        $this->assertResponse(200, ['message' => 'Update successfully'], $this->send('PUT', '/api/users', $headers, $input), '会員は更新できる');
        $user->refresh();
        $this->assertSame('new-user', $user->name, '名前を更新する');
        $this->assertSame('new@example.com', $user->email, 'メールアドレスを更新する');
        $this->assertTrue(Hash::check('new-password', $user->password), '更新したパスワードはハッシュにして保存する');
        /** status は必須だが更新には使われない（#13） */
        $this->assertSame(UserStatus::Free, $user->status, '指定した区分に変更しない');
        $this->assertEqualsCanonicalizing([$this->fixtures['go']->id, $react['id']], $this->tagIds($user), 'タグを指定した内容に置き換える');

        $this->assertStatusCode(200, $this->send('PUT', '/api/users', $headers, $this->userInput()), 'タグを指定せず、自分の名前とメールアドレスのまま更新できる');
        $this->assertSame([], $this->tagIds($user), 'タグを指定しなければすべて外す');

        /** 画面は Cookie で認証する。更新でパスワードのハッシュが変わっても、ログインしたままにする */
        $spa = ['Referer' => 'http://localhost:3000/'];
        $login = $this->send('POST', '/api/users/login', $spa, ['email' => 'new@example.com', 'password' => 'new-password']);
        $this->assertStatusCode(401, $this->send('GET', '/api/users', $spa), 'Cookie を送らなければ認証されない');
        $session = config('session.cookie');
        $this->withCredentials()->withCookie($session, $login->getCookie($session)->getValue());
        $this->assertStatusCode(200, $this->send('GET', '/api/users', $spa), 'Cookie で認証できる');
        $this->assertStatusCode(200, $this->send('PUT', '/api/users', $spa, $this->userInput()), 'Cookie 認証で更新できる');
        $this->assertStatusCode(200, $this->send('GET', '/api/users', $spa), '更新した後も同じ Cookie で使える');
    }

    #[Test]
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

    /**
     * @return list<int> 利用者に付いたタグの ID
     */
    private function tagIds(User $user): array
    {
        return DB::table('tag_user')->where('user_id', $user->id)->orderBy('tag_id')->pluck('tag_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function userInput(array $overrides = []): array
    {
        return array_merge([
            'name' => 'new-user',
            'email' => 'new@example.com',
            'password' => 'new-password',
            'status' => UserStatus::Free->value,
        ], $overrides);
    }
}
