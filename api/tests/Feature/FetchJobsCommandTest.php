<?php

namespace Tests\Feature;

use App\Domain\Entities\Job;
use App\Domain\Entities\Site;
use App\Domain\Services\JobBoardClientInterface;
use App\Infrastructure\Services\JobBoardClient;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

/**
 * 取得元の API は Http::fake で置き換え、実際には呼ばない。
 * 置き換えていない URL は実際に呼ばれるため、どのテストもすべての URL を置き換える。
 */
class FetchJobsCommandTest extends TestCase
{
    use RefreshDatabase;

    private const GREENHOUSE = 'https://boards-api.greenhouse.io/v1/boards/example/jobs?content=true';

    private const LEVER = 'https://api.lever.co/v0/postings/example?mode=json';

    /** ログに出た内容。context の取りこぼしを防ぐため、message とあわせて文字列にする */
    private array $logged = [];

    /** 実際には待たず、待とうとした秒数を残す */
    private array $slept = [];

    /**
     * 画面の出力を Artisan::output() で読むため、出力をモックしない。
     */
    public $mockConsoleOutput = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(JobBoardClientInterface::class, fn () => new JobBoardClient(function (float $seconds) {
            $this->slept[] = $seconds;
        }));

        Log::listen(function ($log) {
            $this->logged[] = $log->message . ' ' . print_r($log->context, true);
        });
    }

    private function useSources(array ...$sources): void
    {
        config(['job_sources.sources' => $sources]);
    }

    private function source(string $type, string $endpoint, ?string $name = null): array
    {
        return ['name' => $name ?? $type, 'type' => $type, 'endpoint' => $endpoint, 'home_url' => 'https://example.com/'];
    }

    private function greenhouse(int $id = 1, array $overrides = []): array
    {
        return array_merge([
            'id' => $id,
            'title' => 'Backend Engineer',
            'absolute_url' => "https://example.com/jobs/{$id}",
            'content' => '&lt;p&gt;Build APIs&lt;/p&gt;',
        ], $overrides);
    }

    private function lever(string $id = 'a1b2-c3'): array
    {
        return [
            'id' => $id,
            'text' => 'Frontend Engineer',
            'hostedUrl' => "https://jobs.lever.co/example/{$id}",
            'description' => '<p>Build screens</p>',
            'lists' => [['text' => 'Skills', 'content' => '<li>React</li>']],
            'additional' => '<p>Remote</p>',
        ];
    }

    public function test_saves_greenhouse_postings_with_raw_payload(): void
    {
        $this->useSources($this->source('greenhouse', self::GREENHOUSE));
        Http::fake(['*' => Http::response(['jobs' => [$this->greenhouse(10)]])]);

        $this->assertSame(0, Artisan::call('batch:fetch-jobs'));

        $job = Job::sole();
        $this->assertSame('10', $job->external_id);
        $this->assertSame('https://example.com/jobs/10', $job->url);
        $this->assertSame("<h1>Backend Engineer</h1>\n<p>Build APIs</p>", $job->content);
        $this->assertSame($this->greenhouse(10), json_decode($job->raw_payload, true));
        $this->assertSame('greenhouse', $job->site->name);
        Http::assertSent(fn ($request) => $request->url() === self::GREENHOUSE);
    }

    public function test_saves_lever_postings_with_all_parts_of_the_body(): void
    {
        $this->useSources($this->source('lever', self::LEVER));
        Http::fake(['*' => Http::response([$this->lever()])]);

        $this->assertSame(0, Artisan::call('batch:fetch-jobs'));

        $job = Job::sole();
        $this->assertSame('a1b2-c3', $job->external_id);
        $this->assertSame(
            "<h1>Frontend Engineer</h1>\n<p>Build screens</p>\n<h2>Skills</h2><ul><li>React</li></ul>\n<p>Remote</p>",
            $job->content
        );
    }

    public function test_does_not_register_the_same_posting_twice(): void
    {
        $this->useSources($this->source('greenhouse', self::GREENHOUSE));
        Http::fake(['*' => Http::sequence()
            ->push(['jobs' => [$this->greenhouse(1), $this->greenhouse(1)]])
            ->push(['jobs' => [$this->greenhouse(1, ['title' => 'Renamed']), $this->greenhouse(2)]]),
        ]);

        Artisan::call('batch:fetch-jobs');
        $this->assertSame(1, Job::count());

        Artisan::call('batch:fetch-jobs');
        $this->assertSame(2, Job::count());
        $this->assertSame(1, Site::count());
        $this->assertStringContainsString('Renamed', Job::where('external_id', '1')->sole()->content);
        $this->assertStringContainsString('追加 1 件、更新 1 件', Artisan::output());
    }

    public function test_same_external_id_from_another_source_is_another_posting(): void
    {
        $this->useSources(
            $this->source('greenhouse', self::GREENHOUSE, 'first'),
            $this->source('greenhouse', self::GREENHOUSE, 'second')
        );
        /** 応答の本文は1回しか読めないため、リクエストごとに作る */
        Http::fake(['*' => fn () => Http::response(['jobs' => [$this->greenhouse(1)]])]);

        Artisan::call('batch:fetch-jobs');

        $this->assertSame(2, Job::count());
    }

    public function test_database_rejects_a_duplicated_external_id(): void
    {
        $site = Site::create(['name' => 'Example', 'home_url' => 'https://example.com/']);
        $attributes = ['site_id' => $site->id, 'external_id' => '1', 'url' => 'https://example.com/1', 'content' => 'content'];
        Job::create($attributes);

        $this->expectException(QueryException::class);
        Job::create($attributes);
    }

    public function test_skips_invalid_postings_and_saves_the_rest(): void
    {
        $this->useSources($this->source('greenhouse', self::GREENHOUSE));
        Http::fake(['*' => Http::response(['jobs' => [
            'not an object',
            $this->greenhouse(1, ['id' => '../etc']),
            $this->greenhouse(2, ['id' => ['nested']]),
            $this->greenhouse(3, ['title' => ' ']),
            $this->greenhouse(4, ['absolute_url' => 'javascript:alert(1)']),
            $this->greenhouse(5, ['absolute_url' => 'https://example.com/' . str_repeat('a', 300)]),
            $this->greenhouse(6),
        ]])]);

        $this->assertSame(0, Artisan::call('batch:fetch-jobs'));

        $this->assertSame(['6'], Job::pluck('external_id')->all());
        $this->assertStringContainsString('失敗 6 件', Artisan::output());
    }

    public function test_failure_to_save_one_posting_does_not_stop_the_rest(): void
    {
        $this->useSources($this->source('greenhouse', self::GREENHOUSE));
        Http::fake(['*' => Http::response(['jobs' => [$this->greenhouse(1), $this->greenhouse(2)]])]);
        Job::creating(function (Job $job) {
            if ($job->external_id === '1') {
                throw new RuntimeException('secret-body');
            }
        });

        $this->assertSame(1, Artisan::call('batch:fetch-jobs'));

        $this->assertSame(['2'], Job::pluck('external_id')->all());
        $this->assertStringContainsString('外部 ID 1', implode("\n", $this->logged));
        $this->assertStringNotContainsString('secret-body', implode("\n", $this->logged));
    }

    /**
     * @dataProvider failures
     */
    public function test_failure_of_one_source_does_not_stop_the_next(callable $response): void
    {
        $this->useSources($this->source('greenhouse', self::GREENHOUSE), $this->source('lever', self::LEVER));
        Http::fake([
            'boards-api.greenhouse.io/*' => $response,
            '*' => Http::response([$this->lever()]),
        ]);

        $this->assertSame(1, Artisan::call('batch:fetch-jobs'));

        $this->assertSame(['a1b2-c3'], Job::pluck('external_id')->all());
        $this->assertSame(['lever'], Site::pluck('name')->all());
        $this->assertStringContainsString('batch:fetch-jobs greenhouse:', implode("\n", $this->logged));
        $this->assertStringNotContainsString('secret-body', implode("\n", $this->logged));
    }

    public function failures(): array
    {
        return [
            'server error' => [fn () => Http::response('secret-body', 500)],
            'redirect' => [fn () => Http::response('', 302, ['Location' => 'https://evil.example/'])],
            'not json' => [fn () => Http::response('<html>secret-body</html>')],
            'unexpected shape' => [fn () => Http::response(['message' => 'secret-body'])],
            'too large' => [fn () => Http::response('{"jobs":[' . str_repeat(' ', 10 * 1024 * 1024) . ']}')],
            'connection error' => [function () {
                throw new ConnectionException('secret-body');
            }],
        ];
    }

    /**
     * @dataProvider disallowedSources
     */
    public function test_does_not_connect_to_a_disallowed_url(string $type, string $endpoint): void
    {
        $this->useSources($this->source($type, $endpoint));
        Http::fake(['*' => Http::response([])]);

        $this->assertSame(1, Artisan::call('batch:fetch-jobs'));

        Http::assertNothingSent();
    }

    public function disallowedSources(): array
    {
        return [
            'other host' => ['lever', 'https://evil.example/v0/postings/example'],
            'host of another type' => ['lever', self::GREENHOUSE],
            'http' => ['lever', 'http://api.lever.co/v0/postings/example'],
            'suffix' => ['lever', 'https://api.lever.co.evil.example/v0/postings/example'],
            'user info' => ['lever', 'https://api.lever.co@evil.example/v0/postings/example'],
            'backslash' => ['lever', 'https://evil.example\\@api.lever.co/v0/postings/example'],
            'port' => ['lever', 'https://api.lever.co:8080/v0/postings/example'],
            'internal address' => ['lever', 'https://169.254.169.254/latest/meta-data'],
            'file' => ['lever', 'file:///etc/passwd'],
            'trailing newline' => ['lever', "https://api.lever.co/v0/postings/example\n"],
            'unknown type' => ['unknown', self::LEVER],
        ];
    }

    public function test_records_the_source_url_and_when_the_posting_was_last_seen(): void
    {
        $this->useSources($this->source('greenhouse', self::GREENHOUSE));
        Http::fake(['*' => Http::sequence()
            ->push(['jobs' => [$this->greenhouse(1), $this->greenhouse(2)]])
            ->push(['jobs' => [$this->greenhouse(1)]]),
        ]);

        $this->travelTo(Carbon::parse('2026-01-01 00:00:00'));
        Artisan::call('batch:fetch-jobs');
        $this->travelTo(Carbon::parse('2026-01-02 00:00:00'));
        Artisan::call('batch:fetch-jobs');

        $seen = Job::where('external_id', '1')->sole();
        $this->assertSame('https://example.com/jobs/1', $seen->url);
        $this->assertSame('greenhouse', $seen->site->name);
        $this->assertSame('2026-01-01', $seen->created_at->toDateString());
        $this->assertSame('2026-01-02', $seen->last_seen_at->toDateString());
        $this->assertSame('2026-01-01', Job::where('external_id', '2')->sole()->last_seen_at->toDateString());
    }

    public function test_does_not_store_personal_data(): void
    {
        $this->useSources($this->source('greenhouse', self::GREENHOUSE));
        Http::fake(['*' => Http::response(['jobs' => [$this->greenhouse(1, [
            'title' => 'Engineer (ask jane@example.com)',
            'content' => '&lt;a href="mailto:john.doe@example.co.jp"&gt;mail&lt;/a&gt; hr&#64;example.com'
                . ' &lt;a href="tel:03-1234-5678"&gt;call&lt;/a&gt; +81 3-1234-5678. Salary 100,000 - 120,000 JPY. logo@2x.png',
            'metadata' => [['name' => 'Hiring Manager', 'value' => 'Jane Doe']],
            'recruiter' => 'Jane Doe',
        ])]])]);

        Artisan::call('batch:fetch-jobs');

        $job = Job::sole();
        foreach (['jane@example.com', 'john.doe', 'hr@example.com', 'Jane Doe', '1234-5678'] as $personal) {
            $this->assertStringNotContainsString($personal, $job->content . $job->raw_payload);
        }
        $this->assertStringContainsString('Salary 100,000 - 120,000 JPY. logo@2x.png', $job->content);
        $this->assertSame(['id', 'title', 'absolute_url', 'content'], array_keys(json_decode($job->raw_payload, true)));
    }

    public function test_keeps_a_long_word_while_looking_for_contacts(): void
    {
        $word = str_repeat('a', 60000);
        $this->useSources($this->source('greenhouse', self::GREENHOUSE));
        Http::fake(['*' => Http::response(['jobs' => [$this->greenhouse(1, ['content' => "{$word} @ hr@example.com"])]])]);

        Artisan::call('batch:fetch-jobs');

        $this->assertStringContainsString("{$word} @ [削除]", Job::sole()->content);
    }

    /**
     * @dataProvider contacts
     */
    public function test_redacts_contact_written_in_another_form(string $written, string $expected): void
    {
        $this->useSources($this->source('lever', self::LEVER));
        Http::fake(['*' => Http::response([['description' => $written] + $this->lever()])]);

        Artisan::call('batch:fetch-jobs');

        $this->assertSame($expected, json_decode(Job::sole()->raw_payload, true)['description']);
    }

    public function contacts(): array
    {
        return [
            'double encoded' => ['mail hr&amp;#64;example.com now', 'mail [削除] now'],
            'invisible characters' => ["mail h\u{200B}r@exam\u{00AD}ple.com now", 'mail [削除] now'],
            'full width' => ["mail hr\u{FF20}example.com now", 'mail [削除] now'],
            'split by a tag' => ['<p>hr@<b>example</b>.com</p>', '<p>[削除]</p>'],
            'percent encoded' => ['<a href="mailto:hr%40example.com">x</a>', '<a href="mailto:[削除]">x</a>'],
            'no break spaces' => ['call +81&nbsp;3&nbsp;1234&nbsp;5678 now', 'call [削除] now'],
            'the rest keeps the original form' => ['&lt;b&gt; ＡＢＣ&nbsp;100%25', '&lt;b&gt; ＡＢＣ&nbsp;100%25'],
        ];
    }

    public function test_drops_unknown_keys_in_nested_values(): void
    {
        $this->useSources($this->source('greenhouse', self::GREENHOUSE));
        Http::fake(['*' => Http::response(['jobs' => [$this->greenhouse(1, [
            'location' => ['name' => 'Tokyo', 'contact' => 'Jane Doe'],
            'departments' => [['id' => 1, 'name' => 'R&D', 'lead' => 'Jane Doe', 'parent_id' => null]],
        ])]])]);

        Artisan::call('batch:fetch-jobs');

        $raw = json_decode(Job::sole()->raw_payload, true);
        $this->assertSame(['name' => 'Tokyo'], $raw['location']);
        $this->assertSame([['id' => 1, 'name' => 'R&D', 'parent_id' => null]], $raw['departments']);
    }

    public function test_reads_the_list_after_other_keys(): void
    {
        $this->useSources($this->source('greenhouse', self::GREENHOUSE));
        $job = json_encode($this->greenhouse(1, ['title' => 'a "quoted" ]} \\ title']));
        Http::fake(['*' => Http::response("{ \"meta\": {\"total\": 1, \"note\": \"]\"}, \"jobs\" : [ {$job} ] }")]);

        $this->assertSame(0, Artisan::call('batch:fetch-jobs'));

        $this->assertSame(1, Job::count());
    }

    public function test_keeps_the_postings_read_before_a_broken_part_and_continues(): void
    {
        $this->useSources($this->source('greenhouse', self::GREENHOUSE), $this->source('lever', self::LEVER));
        Http::fake([
            'boards-api.greenhouse.io/*' => Http::response('{"jobs":[' . json_encode($this->greenhouse(1)) . ',{"id":2'),
            '*' => Http::response([$this->lever()]),
        ]);

        $this->assertSame(1, Artisan::call('batch:fetch-jobs'));

        $this->assertSame(['1', 'a1b2-c3'], Job::orderBy('id')->pluck('external_id')->all());
    }

    public function test_skips_a_posting_over_the_size_limit(): void
    {
        $this->useSources($this->source('greenhouse', self::GREENHOUSE));
        Http::fake(['*' => Http::response(['jobs' => [
            $this->greenhouse(1, ['content' => str_repeat('a', 300 * 1024)]),
            $this->greenhouse(2),
        ]])]);

        Artisan::call('batch:fetch-jobs');

        $this->assertSame(['2'], Job::pluck('external_id')->all());
    }

    public function test_an_unexpected_error_in_one_source_does_not_stop_the_next(): void
    {
        $this->useSources($this->source('greenhouse', self::GREENHOUSE), $this->source('lever', self::LEVER));
        Http::fake([
            'boards-api.greenhouse.io/*' => Http::response(['jobs' => [$this->greenhouse(1)]]),
            '*' => Http::response([$this->lever()]),
        ]);
        Site::creating(function (Site $site) {
            if ($site->name === 'greenhouse') {
                throw new RuntimeException('secret-body');
            }
        });

        $this->assertSame(1, Artisan::call('batch:fetch-jobs'));

        $this->assertSame(['a1b2-c3'], Job::pluck('external_id')->all());
        $this->assertStringNotContainsString('secret-body', implode("\n", $this->logged));
    }

    public function test_database_rejects_a_duplicated_site_name(): void
    {
        Site::create(['name' => 'Example', 'home_url' => 'https://example.com/']);

        $this->expectException(QueryException::class);
        Site::create(['name' => 'Example', 'home_url' => 'https://example.com/']);
    }

    public function test_waits_at_least_one_second_between_requests_and_sends_a_generic_user_agent(): void
    {
        $this->useSources($this->source('greenhouse', self::GREENHOUSE), $this->source('lever', self::LEVER));
        Http::fake([
            'boards-api.greenhouse.io/*' => Http::response(['jobs' => []]),
            '*' => Http::response([]),
        ]);

        Artisan::call('batch:fetch-jobs');

        $this->assertCount(1, $this->slept);
        $this->assertEqualsWithDelta(1.0, $this->slept[0], 0.5);
        Http::assertSent(fn ($request) => $request->header('User-Agent') === ['global-job/1.0']);
    }

    /**
     * @dataProvider retryableStatuses
     */
    public function test_retries_with_exponential_backoff_up_to_the_limit(int $status): void
    {
        $this->useSources($this->source('lever', self::LEVER));
        Http::fake(['*' => fn () => Http::response('', $status)]);

        $this->assertSame(1, Artisan::call('batch:fetch-jobs'));

        Http::assertSentCount(4);
        $this->assertSame([2.0, 4.0, 8.0], $this->slept);
    }

    public function retryableStatuses(): array
    {
        return [[429], [500], [503]];
    }

    public function test_saves_postings_when_a_retry_succeeds(): void
    {
        $this->useSources($this->source('lever', self::LEVER));
        Http::fake(['*' => Http::sequence()->pushStatus(503)->push([$this->lever()])]);

        $this->assertSame(0, Artisan::call('batch:fetch-jobs'));

        $this->assertSame(1, Job::count());
        $this->assertSame([2.0], $this->slept);
    }

    public function test_does_not_retry_a_client_error(): void
    {
        $this->useSources($this->source('lever', self::LEVER));
        Http::fake(['*' => Http::response('', 404)]);

        $this->assertSame(1, Artisan::call('batch:fetch-jobs'));

        Http::assertSentCount(1);
        $this->assertSame([], $this->slept);
    }

    public function test_truncates_a_long_body_to_the_column_size(): void
    {
        $this->useSources($this->source('greenhouse', self::GREENHOUSE));
        Http::fake(['*' => Http::response(['jobs' => [$this->greenhouse(1, ['content' => str_repeat('あ', 30000)])]])]);

        Artisan::call('batch:fetch-jobs');

        $job = Job::sole();
        $this->assertLessThanOrEqual(65535, strlen($job->content));
        $this->assertTrue(mb_check_encoding($job->content, 'UTF-8'));
    }
}
