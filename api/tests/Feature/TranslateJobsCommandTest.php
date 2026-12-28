<?php

namespace Tests\Feature;

use App\Domain\Entities\Company;
use App\Domain\Entities\HtmlTag;
use App\Domain\Entities\Item;
use App\Domain\Entities\Job;
use App\Domain\Entities\Tag;
use App\Domain\Repositories\JobRepositoryInterface;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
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

    protected function setUp(): void
    {
        parent::setUp();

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

    public function test_translates_html_tag_without_item(): void
    {
        /** 翻訳済みの行は対象にしない */
        $this->createItem();
        $htmlTag = $this->createHtmlTag();
        Http::fake(['*' => Http::response($this->completion("```json\n" . $this->translation() . "\n```"))]);

        $this->artisan('batch:translate')
            ->expectsOutput('翻訳が完了しました。成功 1 件、失敗 0 件。')
            ->assertExitCode(0);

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
        $this->artisan('batch:translate')->assertExitCode(0);
        Http::assertSentCount(1);
        $this->assertSame(2, Item::count());
    }

    public function test_limit_option(): void
    {
        $this->createHtmlTag();
        $this->createHtmlTag();
        Http::fake(['*' => Http::response($this->completion($this->translation()))]);

        $this->artisan('batch:translate', ['--limit' => '1'])->assertExitCode(0);

        Http::assertSentCount(1);
        $this->assertSame(1, Item::count());

        $this->artisan('batch:translate', ['--limit' => '0'])->assertExitCode(1);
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
                    return Http::response($this->completion('not json'));
                case 'too long':
                    return Http::response(['error' => ['code' => 'context_length_exceeded']], 400);
                default:
                    return Http::response($this->completion($this->translation()));
            }
        });

        $this->artisan('batch:translate')
            ->expectsOutput('翻訳が完了しました。成功 1 件、失敗 2 件。')
            ->assertExitCode(0);
        $this->artisan('batch:translate')->assertExitCode(0);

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
            $this->artisan('batch:translate')->run();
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
     * @dataProvider serviceErrors
     */
    public function test_service_error_fails_without_marking_or_logging_the_body(int $status, array $body): void
    {
        $htmlTag = $this->createHtmlTag();
        Http::fake(['*' => Http::response($body, $status)]);
        $logged = [];
        Log::listen(function ($message) use (&$logged) {
            $logged[] = $message->message;
        });

        $this->artisan('batch:translate')->assertExitCode(1);

        $this->assertNull($htmlTag->fresh()->translation_failed_at);
        $this->assertSame(0, Item::count());
        $this->assertCount(1, $logged);
        $this->assertStringNotContainsString('dummy-key', $logged[0]);
        $this->assertStringNotContainsString('response-body', $logged[0]);
    }

    public function serviceErrors(): array
    {
        return [
            'unauthorized' => [401, ['error' => ['message' => 'response-body dummy-key']]],
            'rate limited' => [429, ['error' => ['message' => 'response-body']]],
            'server error' => [500, ['error' => ['message' => 'response-body']]],
            'no choices' => [200, ['message' => 'response-body']],
        ];
    }

    public function test_connection_error_fails(): void
    {
        $this->createHtmlTag();
        Http::fake(function () {
            throw new ConnectionException('timeout');
        });

        $this->artisan('batch:translate')->assertExitCode(1);

        $this->assertSame(0, Item::count());
    }

    public function test_missing_key_fails_without_calling_api(): void
    {
        config(['services.openai.key' => null]);
        $this->createHtmlTag();
        Http::fake();

        $this->artisan('batch:translate')->assertExitCode(1);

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
