<?php

namespace Tests\Feature;

use App\Enums\Category;
use App\Enums\ContractType;
use App\Enums\RemoteType;
use App\Models\Company;
use App\Models\Country;
use App\Models\JobImport;
use App\Models\JobPosting;
use App\Models\JobPostingLocation;
use App\Models\JobSource;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * API のテストで使う、固定の値を持つデータと、リクエストと応答の検査。
 */
trait InteractsWithApi
{
    /** @var array<string, Company|JobSource|Tag> キーで引く固定のデータ */
    private array $fixtures = [];

    private int $sequence = 0;

    private function createFixtures(): void
    {
        $japan = Country::factory()->create(['code' => 'JP', 'name' => '日本']);
        $canada = Country::factory()->create(['code' => 'CA', 'name' => 'カナダ']);
        $source = JobSource::factory()->create();

        /** job_imports の ID と job_postings の ID をずらし、取り違えを検出できるようにする */
        JobImport::factory()->for($source)->create();

        $this->fixtures = [
            'source' => $source,
            'company' => Company::factory()->for($japan)->create(['name' => 'ABC']),
            'otherCompany' => Company::factory()->for($canada)->create(['name' => 'XYZ']),
            'php' => Tag::factory()->create(['name' => 'PHP']),
            'go' => Tag::factory()->create(['name' => 'Go']),
            'react' => Tag::factory()->create(['name' => 'React']),
        ];
    }

    /**
     * @param list<string> $tags fixtures のキー
     * @param array<string, mixed> $attributes 上書きする列
     */
    private function createPosting(array $tags = [], array $attributes = []): JobPosting
    {
        $number = ++$this->sequence;
        $jobImport = JobImport::factory()->for($this->fixtures['source'])->create(['url' => "https://example.com/jobs/{$number}"]);
        $posting = JobPosting::factory()->for($jobImport)->create(array_merge([
            'company_id' => $this->fixtures['company']->id,
            'title' => "求人{$number}",
            'description' => "本文{$number}",
            'category' => Category::Backend,
            'contract_type' => ContractType::Outsourcing,
            'remote_type' => RemoteType::FullRemote,
            'salary_min' => 500000,
            'salary_max' => 600000,
            'salary_currency' => 'JPY',
            'salary_interval' => 'month',
            'raw_salary' => '50万円/月',
            'published_on' => '2023-07-01',
            'image_url' => 'https://example.com/image.png',
        ], $attributes));
        JobPostingLocation::factory()->for($posting)->create();

        foreach ($tags as $tag) {
            $posting->tags()->attach($this->fixtures[$tag]->id);
        }

        return $posting;
    }

    /**
     * API が返す求人1件分の形。
     *
     * @param list<string> $tags fixtures のキー
     * @return array<string, mixed>
     */
    private function expectedPosting(JobPosting $posting, array $tags): array
    {
        return [
            'id' => $posting->id,
            'title' => $posting->title,
            'description' => $posting->description,
            'published_on' => '2023-07-01',
            'image_url' => 'https://example.com/image.png',
            'salary' => ['min' => '500000.00', 'max' => '600000.00', 'currency' => 'JPY', 'interval' => 'month', 'raw' => '50万円/月'],
            'company' => [
                'id' => $this->fixtures['company']->id,
                'name' => 'ABC',
                'country' => ['code' => 'JP', 'name' => '日本'],
            ],
            'locations' => [[
                'country_code' => 'JP',
                'subdivision_code' => 'JP-13',
                'city_name' => '渋谷区',
                'latitude' => '35.6618000',
                'longitude' => '139.7041000',
                'raw_location' => '東京都渋谷区',
            ]],
            'category' => ['id' => Category::Backend->value, 'name' => 'バックエンドエンジニア'],
            'contract_type' => ['id' => ContractType::Outsourcing->value, 'name' => '業務委託'],
            'tag' => array_map(fn ($tag) => [
                'id' => $this->fixtures[$tag]->id,
                'name' => $this->fixtures[$tag]->name,
            ], $tags),
            'remote_type' => ['id' => RemoteType::FullRemote->value, 'name' => 'フルリモート'],
        ];
    }

    /**
     * @param list<string> $tags fixtures のキー
     */
    private function createMember(array $tags = [], string $email = 'member@example.com'): User
    {
        $user = User::factory()->create(['name' => $email, 'email' => $email]);

        foreach ($tags as $tag) {
            $user->tags()->attach($this->fixtures[$tag]->id);
        }

        return $user;
    }

    /**
     * @return array<string, string> 新しく発行したトークンのヘッダー
     */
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
     *
     * @param array<string, string> $headers
     * @param array<string, mixed> $data
     * @return TestResponse<Response>
     */
    private function send(string $method, string $uri, array $headers = [], array $data = []): TestResponse
    {
        $this->forgetAuthentication();

        return $this->json($method, $uri, $data, $headers);
    }

    /**
     * キーの順序は問わず、型と配列の並びは比べる。
     *
     * @param mixed $expected
     * @param mixed $actual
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
     *
     * @param TestResponse<Response> $response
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
     *
     * @param mixed $body 期待する本文の全体
     * @param TestResponse<Response> $response
     */
    private function assertResponse(int $status, $body, TestResponse $response, string $message): void
    {
        $this->assertStatusCode($status, $response, "{$message}（ステータス）");
        $this->assertSameJson($body, $response->json(), "{$message}（本文）");
    }

    /**
     * エラーになる項目は過不足なく比べる。
     *
     * @param list<string> $keys
     * @param TestResponse<Response> $response
     */
    private function assertValidationErrors(array $keys, TestResponse $response, string $message): void
    {
        $this->assertStatusCode(422, $response, "{$message}（ステータス）");
        $this->assertEqualsCanonicalizing($keys, array_keys($response->json('errors') ?? []), "{$message}（エラーの項目）");
    }
}
