<?php

namespace Tests\Feature;

use App\Domain\Entities\Company;
use App\Domain\Entities\HtmlTag;
use App\Domain\Entities\Item;
use App\Domain\Entities\Job;
use App\Domain\Entities\Tag;
use App\Domain\Repositories\JobRepositoryInterface;
use App\Domain\Repositories\TranslationRepositoryInterface;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * OpenAI API は Http::fake で置き換え、実際には呼ばない。
 */
class TranslateJobsCommandTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTestData;

    /** ログに出た内容。context の取りこぼしを防ぐため、message とあわせて文字列にする */
    private array $logged = [];

    /**
     * 画面の出力を Artisan::output() で読むため、出力をモックしない。
     * モックすると RefreshDatabase の migrate で差し替わった出力先が残り、常に空になる。
     */
    public $mockConsoleOutput = false;

    protected function setUp(): void
    {
        parent::setUp();

        Log::listen(function ($log) {
            $this->logged[] = $log->message . ' ' . print_r($log->context, true);
        });

        config(['services.openai.key' => 'dummy-key-for-test']);
        $this->createMasters();
    }

    private function createHtmlTag(string $content = 'original'): HtmlTag
    {
        $job = Job::create(['site_id' => $this->master['site']->id, 'url' => 'https://example.com/new', 'content' => $content]);

        return HtmlTag::create(['job_id' => $job->id, 'title' => 'title', 'body' => 'body', 'language_id' => $this->master['language']->id]);
    }

    private function completion(string $content): array
    {
        return ['choices' => [['message' => ['content' => $content]]]];
    }

    private function translation(array $overrides = []): string
    {
        return json_encode(array_merge([
            'title' => 'バックエンド開発者',
            'body' => 'API を開発する',
            'company_name' => 'New Company',
            'company_country_name' => 'ドイツ',
            'company_address' => 'Berlin',
            'price' => '60万円/月',
            'category_name' => 'バックエンドエンジニア',
            'contract_type_name' => '業務委託',
            'remote_name' => 'フルリモート',
            'published_at' => '2023-07-01',
            'image_url' => 'https://example.com/a.png',
            'tag' => ['PHP', 'Docker'],
        ], $overrides), JSON_UNESCAPED_UNICODE);
    }

    /**
     * コマンドを実行し、画面とログのどちらにもキーと応答の本文が出ていないことを確かめる。
     */
    private function assertFailsWithoutLeaking(): void
    {
        $this->assertSame(1, $this->artisan('batch:translate'));
        $this->assertCount(1, $this->logged);
        $this->assertNothingLeaked(Artisan::output());
    }

    private function assertNothingLeaked(string $output): void
    {
        /** 出力が取れていないと、何も漏れていないように見える */
        $this->assertNotSame('', $output);

        foreach (array_merge([$output], $this->logged) as $text) {
            $this->assertStringNotContainsString('dummy-key', $text);
            $this->assertStringNotContainsString('response-body', $text);
        }
    }

    public function test_translates_html_tag_without_item(): void
    {
        /** 翻訳済みの行は対象にしない */
        $this->createItem();
        $htmlTag = $this->createHtmlTag();
        Http::fake(['*' => Http::response($this->completion("```json\n" . $this->translation() . "\n```"))]);

        $this->assertSame(0, $this->artisan('batch:translate'));
        $this->assertStringContainsString('翻訳が完了しました。成功 1 件、失敗 0 件。', Artisan::output());

        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.openai.com/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer dummy-key-for-test')
                && $request['messages'][1]['content'] === 'original';
        });

        $item = Item::where('html_tag_id', $htmlTag->id)->sole();
        $this->assertSame('バックエンド開発者', $item->title);
        $this->assertSame('60万円/月', $item->price);
        $this->assertSame('New Company', $item->company->name);
        $this->assertSame('ドイツ', $item->company->country->name);
        $this->assertSame($this->master['category']->id, (int) $item->category_id);
        $this->assertSame(['PHP', 'Docker'], $item->itemTags->map->tag->pluck('name')->all());
        $this->assertSame(1, Tag::where('name', 'PHP')->count());

        /** API の詳細が読める形で保存されていること */
        $this->assertSame('New Company', $this->app->make(JobRepositoryInterface::class)->getJobById($item->id)['company']['name']);

        /** 2回目は対象がないため、API を呼ばず行も増えない */
        $this->assertSame(0, $this->artisan('batch:translate'));
        Http::assertSentCount(1);
        $this->assertSame(2, Item::count());
    }

    public function test_limit_option(): void
    {
        $this->createHtmlTag();
        $this->createHtmlTag();
        Http::fake(['*' => Http::response($this->completion($this->translation()))]);

        $this->assertSame(0, $this->artisan('batch:translate', ['--limit' => '1']));

        Http::assertSentCount(1);
        $this->assertSame(1, Item::count());

        $this->assertSame(1, $this->artisan('batch:translate', ['--limit' => '0']));
        Http::assertSentCount(1);
    }

    public function test_unusable_response_is_skipped_from_next_run(): void
    {
        $broken = $this->createHtmlTag('broken');
        $valid = $this->createHtmlTag('valid');
        $tooLong = $this->createHtmlTag('too long');
        Http::fake(function ($request) {
            switch ($request['messages'][1]['content']) {
                case 'broken':
                    return Http::response($this->completion('not json response-body'));
                case 'too long':
                    return Http::response(['error' => ['code' => 'context_length_exceeded']], 400);
                default:
                    return Http::response($this->completion($this->translation()));
            }
        });

        $this->assertSame(0, $this->artisan('batch:translate'));
        $output = Artisan::output();
        $this->assertStringContainsString('翻訳が完了しました。成功 1 件、失敗 2 件。', $output);
        $this->assertNotEmpty($this->logged);
        $this->assertNothingLeaked($output);
        $this->assertSame(0, $this->artisan('batch:translate'));

        Http::assertSentCount(3);
        $this->assertNotNull($broken->fresh()->translation_failed_at);
        $this->assertNotNull($tooLong->fresh()->translation_failed_at);
        $this->assertNull($valid->fresh()->translation_failed_at);
        $this->assertSame(1, Item::count());
    }

    public function test_save_is_rolled_back_when_a_write_fails(): void
    {
        $this->createHtmlTag();
        Http::fake(['*' => Http::response($this->completion($this->translation()))]);
        Tag::creating(function () {
            throw new \LogicException('write failed');
        });
        $companies = Company::count();

        try {
            $this->artisan('batch:translate');
            $this->fail('例外が投げられていない');
        } catch (\LogicException $e) {
            $this->assertSame('write failed', $e->getMessage());
        } finally {
            Tag::flushEventListeners();
        }

        $this->assertSame(0, Item::count());
        $this->assertSame($companies, Company::count());
    }

    /**
     * @dataProvider contentErrors
     */
    public function test_response_caused_by_content_does_not_block_following_rows(int $status, array $body): void
    {
        $rejected = $this->createHtmlTag('rejected');
        $this->createHtmlTag('valid');
        Http::fake(function ($request) use ($status, $body) {
            return $request['messages'][1]['content'] === 'rejected'
                ? Http::response($body, $status)
                : Http::response($this->completion($this->translation()));
        });

        $this->assertSame(0, $this->artisan('batch:translate', ['--limit' => '1']));
        $this->assertSame(0, $this->artisan('batch:translate', ['--limit' => '1']));

        Http::assertSentCount(2);
        $this->assertNotNull($rejected->fresh()->translation_failed_at);
        $this->assertSame(1, Item::count());
        $this->assertNothingLeaked(Artisan::output());
    }

    public function contentErrors(): array
    {
        $error = fn (string $code) => [400, ['error' => ['code' => $code, 'message' => 'response-body']]];

        return [
            'broken json' => [200, $this->completion('{"title": "response-body",}')],
            'null content' => [200, ['choices' => [['message' => ['content' => null], 'finish_reason' => 'content_filter']]]],
            'context length' => $error('context_length_exceeded'),
            'content policy' => $error('content_policy_violation'),
            'content filter' => $error('content_filter'),
            'invalid prompt' => $error('invalid_prompt'),
        ];
    }

    /**
     * @dataProvider serviceErrors
     */
    public function test_service_error_fails_without_marking_or_leaking(int $status, array $body): void
    {
        $htmlTag = $this->createHtmlTag();
        Http::fake(['*' => Http::response($body, $status)]);

        $this->assertFailsWithoutLeaking();

        $this->assertNull($htmlTag->fresh()->translation_failed_at);
        $this->assertSame(0, Item::count());
    }

    public function serviceErrors(): array
    {
        return [
            'bad request' => [400, ['error' => ['code' => 'unsupported_parameter', 'message' => 'response-body']]],
            'unauthorized' => [401, ['error' => ['message' => 'response-body dummy-key']]],
            'rate limited' => [429, ['error' => ['message' => 'response-body']]],
            'server error' => [500, ['error' => ['message' => 'response-body']]],
            'no choices' => [200, ['message' => 'response-body']],
        ];
    }

    public function test_connection_error_fails_without_leaking(): void
    {
        $this->createHtmlTag();
        Http::fake(function () {
            throw new ConnectionException('timeout dummy-key response-body');
        });

        $this->assertFailsWithoutLeaking();

        $this->assertSame(0, Item::count());
    }

    /**
     * @dataProvider malformedKeys
     */
    public function test_malformed_key_fails_without_calling_api_or_leaking(string $key): void
    {
        config(['services.openai.key' => $key]);
        $this->createHtmlTag();
        Http::fake();

        $this->assertFailsWithoutLeaking();

        Http::assertNothingSent();
    }

    public function malformedKeys(): array
    {
        return [
            'line feed' => ["dummy-key-head\ndummy-key-tail"],
            'carriage return' => ["dummy-key-head\r\ndummy-key-tail"],
            'space' => ['dummy-key-head dummy-key-tail'],
            'control character' => ["dummy-key-head\x00dummy-key-tail"],
            'multibyte' => ['dummy-key-あ'],
        ];
    }

    public function test_surrounding_whitespace_of_key_is_ignored(): void
    {
        config(['services.openai.key' => " dummy-key-for-test\r\n"]);
        $this->createHtmlTag();
        Http::fake(['*' => Http::response($this->completion($this->translation()))]);

        $this->assertSame(0, $this->artisan('batch:translate'));

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer dummy-key-for-test'));
    }

    public function test_saving_twice_does_not_duplicate_item(): void
    {
        $htmlTag = $this->createHtmlTag();
        Http::fake(['*' => Http::response($this->completion($this->translation()))]);
        $this->assertSame(0, $this->artisan('batch:translate'));

        $this->app->make(TranslationRepositoryInterface::class)->save($htmlTag->id, []);

        $this->assertSame(1, Item::count());
    }

    public function test_missing_key_fails_without_calling_api(): void
    {
        config(['services.openai.key' => null]);
        $this->createHtmlTag();
        Http::fake();

        $this->assertSame(1, $this->artisan('batch:translate'));

        Http::assertNothingSent();
    }

    public function test_command_is_scheduled_without_overlapping(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(fn ($event) => str_contains($event->command, 'batch:translate'));

        $this->assertCount(1, $events);
        $this->assertSame('0 * * * *', $events->first()->expression);
        $this->assertTrue($events->first()->withoutOverlapping);
    }
}
