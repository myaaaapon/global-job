<?php

namespace Tests\Feature;

use App\Domain\Entities\Category;
use App\Domain\Entities\Company;
use App\Domain\Entities\ContractType;
use App\Domain\Entities\Country;
use App\Domain\Entities\HtmlTag;
use App\Domain\Entities\Item;
use App\Domain\Entities\ItemTag;
use App\Domain\Entities\Job;
use App\Domain\Entities\Language;
use App\Domain\Entities\Remote;
use App\Domain\Entities\Site;
use App\Domain\Entities\Tag;
use App\Domain\Entities\User;
use App\Domain\Entities\UserStatus;
use App\Domain\Entities\UserTag;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;

/**
 * シーダーのデータを差し替えても期待値が変わらないように、テストで使うデータはここで作る。
 */
trait CreatesTestData
{
    private array $master = [];

    private int $sequence = 0;

    private function createMasters(): void
    {
        foreach ([UserStatus::ADMIN => '管理者', UserStatus::FREE_USER => '無料ユーザー', UserStatus::PAID_USER => '有料ユーザー'] as $id => $name) {
            UserStatus::forceCreate(['id' => $id, 'name' => $name]);
        }

        $japan = Country::create(['name' => '日本']);
        $canada = Country::create(['name' => 'カナダ']);
        $site = Site::create(['name' => 'Example', 'home_url' => 'https://example.com/']);

        /** jobs の ID と items の ID をずらし、取り違えを検出できるようにする */
        Job::create(['site_id' => $site->id, 'url' => 'https://example.com/unused', 'content' => 'unused']);

        $this->master = [
            'site' => $site,
            'language' => Language::create(['name' => '日本語']),
            'category' => Category::create(['name' => 'バックエンドエンジニア']),
            'otherCategory' => Category::create(['name' => 'クラウドエンジニア']),
            'contractType' => ContractType::create(['name' => '業務委託']),
            'remote' => Remote::create(['name' => 'フルリモート']),
            'otherRemote' => Remote::create(['name' => '週3回出社']),
            'company' => Company::create(['name' => 'ABC', 'address' => 'Tokyo', 'country_id' => $japan->id]),
            'otherCompany' => Company::create(['name' => 'XYZ', 'address' => 'Toronto', 'country_id' => $canada->id]),
            'php' => Tag::create(['name' => 'PHP']),
            'go' => Tag::create(['name' => 'Go']),
            'react' => Tag::create(['name' => 'React']),
        ];
    }

    private function createItem(array $tags = [], array $attributes = []): Item
    {
        $number = ++$this->sequence;
        $job = Job::create([
            'site_id' => $this->master['site']->id,
            'url' => "https://example.com/jobs/{$number}",
            'content' => 'content',
        ]);
        $htmlTag = HtmlTag::create([
            'job_id' => $job->id,
            'title' => 'title',
            'body' => 'body',
            'language_id' => $this->master['language']->id,
        ]);
        $item = Item::create(array_merge([
            'html_tag_id' => $htmlTag->id,
            'title' => "求人{$number}",
            'body' => "本文{$number}",
            'company_id' => $this->master['company']->id,
            'price' => '50万円/月',
            'category_id' => $this->master['category']->id,
            'contract_type_id' => $this->master['contractType']->id,
            'remote_id' => $this->master['remote']->id,
            'published_at' => '2023-07-01',
            'image_url' => 'https://example.com/image.png',
        ], $attributes));

        foreach ($tags as $tag) {
            ItemTag::create(['item_id' => $item->id, 'tag_id' => $this->master[$tag]->id]);
        }

        return $item;
    }

    /**
     * API が返す求人1件分の形。
     */
    private function expectedItem(Item $item, array $tags): array
    {
        $company = $this->master['company'];

        return [
            'id' => $item->id,
            'title' => $item->title,
            'body' => $item->body,
            'published_at' => '2023-07-01',
            'image_url' => 'https://example.com/image.png',
            'price' => '50万円/月',
            'company' => [
                'id' => $company->id,
                'name' => 'ABC',
                'address' => 'Tokyo',
                'country' => ['id' => $company->country_id, 'name' => '日本'],
            ],
            'category' => ['id' => $this->master['category']->id, 'name' => 'バックエンドエンジニア'],
            'contract_type' => ['id' => $this->master['contractType']->id, 'name' => '業務委託'],
            'tag' => array_map(fn ($tag) => [
                'id' => $this->master[$tag]->id,
                'name' => $this->master[$tag]->name,
            ], $tags),
            'remote' => ['id' => $this->master['remote']->id, 'name' => 'フルリモート'],
        ];
    }

    private function createMember(array $tags = [], string $email = 'member@example.com'): User
    {
        $user = User::create([
            'name' => $email,
            'email' => $email,
            'password' => Hash::make('password'),
            'status_id' => UserStatus::FREE_USER,
        ]);

        foreach ($tags as $tag) {
            UserTag::create(['user_id' => $user->id, 'tag_id' => $this->master[$tag]->id]);
        }

        return $user;
    }

    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer ' . $user->createToken('test')->plainTextToken];
    }

    /**
     * テストではアプリが使い回されるため、前のリクエストの認証状態を捨てる。
     * auth:sanctum は既定のガードも書き換えるので、web に戻す。
     * ログインはセッションにも利用者を残し、Sanctum はトークンより先にそれを見るので、セッションも空にする。
     */
    private function forgetAuthentication(): void
    {
        Auth::shouldUse('web');
        Auth::forgetGuards();
        $this->app['session']->flush();
    }

    /**
     * 1つのテストで認証の異なるリクエストを続けて送るため、毎回、前の認証状態を捨ててから送る。
     */
    private function send(string $method, string $uri, array $headers = [], array $data = []): TestResponse
    {
        $this->forgetAuthentication();

        return $this->json($method, $uri, $data, $headers);
    }

    /**
     * キーの順序は問わず、型と配列の並びは比べる。
     */
    private function assertSameJson($expected, $actual, string $message): void
    {
        $sort = function ($value) use (&$sort) {
            if (is_array($value)) {
                $value = array_map($sort, $value);
                ksort($value);
            }

            return $value;
        };

        $this->assertSame($sort($expected), $sort($actual), $message);
    }

    /**
     * 失敗したときに原因が分かるように、例外のメッセージか本文を説明に足す。
     */
    private function assertStatusCode(int $status, TestResponse $response, string $message): void
    {
        $exception = $response->exception;
        if ($exception instanceof ValidationException) {
            $cause = 'ValidationException: ' . implode(', ', array_keys($exception->errors()));
        } else {
            $cause = $exception ? get_class($exception) . ': ' . $exception->getMessage() : $response->getContent();
        }

        $this->assertSame($status, $response->status(), "{$message}（応答: " . Str::limit($cause, 500) . '）');
    }

    /**
     * ステータスと本文全体を比べる。
     */
    private function assertResponse(int $status, $body, TestResponse $response, string $message): void
    {
        $this->assertStatusCode($status, $response, "{$message}（ステータス）");
        $this->assertSameJson($body, $response->json(), "{$message}（本文）");
    }

    /**
     * エラーになる項目は過不足なく比べる。
     */
    private function assertValidationErrors(array $keys, TestResponse $response, string $message): void
    {
        $this->assertStatusCode(422, $response, "{$message}（ステータス）");
        $this->assertEqualsCanonicalizing($keys, array_keys($response->json('errors') ?? []), "{$message}（エラーの項目）");
    }
}
