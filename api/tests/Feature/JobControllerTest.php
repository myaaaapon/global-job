<?php

namespace Tests\Feature;

use App\Enums\Category;
use App\Enums\ContractType;
use App\Enums\JobSort;
use App\Enums\RemoteType;
use App\Models\Country;
use App\Models\JobPosting;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * JobController のメソッドと同じ名前のテストを1つずつ置く。どちらの API も認証なしで呼べる。
 *
 * 非会員には報酬と求人元 URL を返さない。
 */
class JobControllerTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createFixtures();
    }

    #[Test]
    public function index(): void
    {
        /** 1つのテストで送るリクエストが、API の1分あたりの回数制限を超える */
        $this->withoutMiddleware(ThrottleRequests::class);

        $response = $this->send('GET', '/api/jobs');
        $this->assertStatusCode(200, $response, '求人が0件でも404にしない');
        $this->assertSame([], $response->json('data'), '求人が0件なら一覧は空');
        $this->assertSame(0, $response->json('meta.total'), '求人が0件なら総件数は0');

        $base = $this->createPosting(['php']);

        $response = $this->send('GET', '/api/jobs');
        $this->assertStatusCode(200, $response, '非会員も一覧を取得できる');
        $this->assertSameJson([Arr::except($this->expectedPosting($base, ['php']), 'salary')], $response->json('data'), '非会員の一覧の内容（全項目を比べる。報酬は含まない）');
        $this->assertSame(1, $response->json('meta.total'), '非会員の一覧の総件数');
        $this->assertEqualsCanonicalizing(['data', 'links', 'meta'], array_keys($response->json()), '一覧の応答の構成');
        $this->assertEqualsCanonicalizing(['first', 'last', 'prev', 'next'], array_keys($response->json('links')), 'ページ送りの links の項目');
        $this->assertEqualsCanonicalizing(
            ['current_page', 'from', 'last_page', 'links', 'path', 'per_page', 'to', 'total'],
            array_keys($response->json('meta')),
            'ページ送りの meta の項目'
        );

        $response = $this->send('GET', '/api/jobs', $this->bearer($this->createMember()));
        $this->assertStatusCode(200, $response, '会員は一覧を取得できる');
        $this->assertSameJson([$this->expectedPosting($base, ['php'])], $response->json('data'), '会員の一覧の内容（全項目を比べる。報酬を含む）');
        $this->assertSame(1, $response->json('meta.current_page'), '指定がなければ1ページ目');
        $this->assertSame(10, $response->json('meta.per_page'), '指定がなければ10件ずつ');
        $this->assertSame(1, $response->json('meta.total'), '会員の一覧の総件数');

        $category = $this->createPosting(['php'], ['category' => Category::Cloud]);
        $country = $this->createPosting(['php'], ['company_id' => $this->fixtures['otherCompany']->id]);
        $remote = $this->createPosting(['php'], ['remote_type' => RemoteType::OfficeThreeDaysAWeek]);
        $tag = $this->createPosting(['go']);
        $all = [$base->id, $category->id, $country->id, $remote->id, $tag->id];
        $filters = [
            ['カテゴリで絞り込む', 'categories[]=' . Category::Cloud->value, [$category->id]],
            ['国で絞り込む', 'company_country_codes[]=CA', [$country->id]],
            ['勤務形態で絞り込む', 'remote_types[]=' . RemoteType::OfficeThreeDaysAWeek->value, [$remote->id]],
            ['タグで絞り込む', 'tags[]=' . $this->fixtures['go']->id, [$tag->id]],
            ['複数のタグはいずれかに一致', 'tags[]=' . $this->fixtures['php']->id . '&tags[]=' . $this->fixtures['go']->id, $all],
        ];

        foreach ($filters as [$condition, $query, $expected]) {
            $response = $this->send('GET', "/api/jobs?{$query}");
            $this->assertStatusCode(200, $response, "{$condition}（ステータス）");
            $this->assertEqualsCanonicalizing($expected, array_column($response->json('data'), 'id'), $condition);
        }

        for ($i = count($all); $i < 11; $i++) {
            $this->createPosting();
        }

        $response = $this->send('GET', '/api/jobs');
        $this->assertStatusCode(200, $response, '11件ある一覧を取得できる');
        $this->assertCount(10, $response->json('data'), '指定がなければ10件で区切る');

        $response = $this->send('GET', '/api/jobs?limit=10');
        $this->assertStatusCode(200, $response, 'limit=10 を受け付ける');
        $this->assertCount(10, $response->json('data'), 'limit=10 なら10件で区切る');
        $this->assertSame(10, $response->json('meta.per_page'), 'limit=10 が per_page になる');

        $response = $this->send('GET', '/api/jobs?limit=30');
        $this->assertStatusCode(200, $response, 'limit=30 を受け付ける');
        $this->assertCount(11, $response->json('data'), 'limit=30 なら11件すべて返す');
        $this->assertSame(30, $response->json('meta.per_page'), 'limit が per_page になる');

        $response = $this->send('GET', '/api/jobs?limit=20&categories[]=999&company_country_codes[]=ZZ&remote_types[]=999&contract_types[]=999&tags[]=999');
        $this->assertValidationErrors(['limit', 'categories.0', 'company_country_codes.0', 'remote_types.0', 'contract_types.0', 'tags.0'], $response, '不正な検索条件を拒否する');
        $this->assertSame('入力エラーが発生しました。', $response->json('message'), '入力エラーのメッセージ');

        $this->assertValidationErrors(['tags.0'], $this->send('GET', '/api/jobs?tags[]=abc'), '整数でないタグを拒否する');

        $id = $this->fixtures['php']->id;
        $this->assertValidationErrors(['tags.0', 'tags.1'], $this->send('GET', "/api/jobs?tags[]={$id}&tags[]={$id}"), '重複したタグを拒否する');
        $this->assertValidationErrors(['tags.0'], $this->send('GET', "/api/jobs?tags[0][id]={$id}"), '入れ子のタグを拒否する');

        $this->assertValidationErrors(
            ['categories', 'company_country_codes', 'remote_types', 'contract_types', 'tags'],
            $this->send('GET', "/api/jobs?categories=1&company_country_codes=JP&remote_types=1&contract_types=1&tags={$id}"),
            '配列でない指定を拒否する'
        );
        $this->assertValidationErrors(['q', 'sort'], $this->send('GET', '/api/jobs?sort=old&q=' . str_repeat('a', 101)), '長すぎるキーワードと知らない並び順を拒否する');
        $this->assertSame(
            'sortには new を指定してください。報酬順 (high、low) は会員だけが使えます。',
            $this->send('GET', '/api/jobs?sort=old')->json('errors.sort.0'),
            '非会員には指定できる並び順を示す'
        );
        $this->assertStatusCode(200, $this->send('GET', '/api/jobs?q=' . str_repeat('a', 100)), '100文字のキーワードは受け付ける');

        $this->assertDuplicatedValues();
        $this->assertMaxFilterValues();
        $this->assertMultipleConditions();
        $this->assertKeyword();
        $this->assertSortOrders();
        $this->assertFacets();
    }

    /**
     * 同じ値の重複は、タグ以外の条件でも拒否する。
     */
    private function assertDuplicatedValues(): void
    {
        $values = [
            'categories' => Category::Backend->value,
            'company_country_codes' => 'JP',
            'remote_types' => RemoteType::FullRemote->value,
            'contract_types' => ContractType::Outsourcing->value,
        ];

        foreach ($values as $key => $value) {
            $response = $this->send('GET', "/api/jobs?{$key}[]={$value}&{$key}[]={$value}");
            $this->assertValidationErrors(["{$key}.0", "{$key}.1"], $response, "重複した {$key} を拒否する");
        }
    }

    /**
     * 1つの条件に指定できる値は50個までにする。
     */
    private function assertMaxFilterValues(): void
    {
        $ids = [$this->fixtures['php']->id, $this->fixtures['go']->id, $this->fixtures['react']->id];

        for ($i = count($ids); $i < 51; $i++) {
            $ids[] = Tag::factory()->create(['name' => "タグ{$i}"])->id;
        }

        $query = fn (string $key, array $values) => http_build_query([$key => $values]);

        $response = $this->send('GET', '/api/jobs?' . $query('tags', array_slice($ids, 0, 50)));
        $this->assertStatusCode(200, $response, '50個のタグは受け付ける');
        $this->assertValidationErrors(['tags'], $this->send('GET', '/api/jobs?' . $query('tags', $ids)), '51個のタグを拒否する');

        /** 他の条件は有効な値が51個もないため、要素ごとのエラーも出る。件数のエラーが含まれることだけを確かめる */
        foreach (['categories', 'company_country_codes', 'remote_types', 'contract_types'] as $key) {
            $response = $this->send('GET', '/api/jobs?' . $query($key, range(1, 51)));
            $this->assertStatusCode(422, $response, "51個の {$key} を拒否する");
            $this->assertArrayHasKey($key, $response->json('errors'), "{$key} の件数のエラーを返す");
        }
    }

    /**
     * 同じ条件の複数の値はいずれかに一致し、異なる条件はすべてに一致することを確かめる。
     */
    private function assertMultipleConditions(): void
    {
        JobPosting::query()->delete();

        $base = $this->createPosting(['php']);
        $cloud = $this->createPosting(['go'], [
            'category' => Category::Cloud,
            'company_id' => $this->fixtures['otherCompany']->id,
            'remote_type' => RemoteType::OfficeMonthly,
            'contract_type' => ContractType::FullTime,
        ]);
        $mobile = $this->createPosting(['react'], [
            'category' => Category::Mobile,
            'remote_type' => RemoteType::Other,
            'contract_type' => ContractType::Freelance,
        ]);
        $go = $this->fixtures['go']->id;
        $react = $this->fixtures['react']->id;

        $this->assertFiltered([
            ['契約形態で絞り込む', 'contract_types[]=' . ContractType::FullTime->value, [$cloud->id]],
            ['複数の職種', 'categories[]=' . Category::Cloud->value . '&categories[]=' . Category::Mobile->value, [$cloud->id, $mobile->id]],
            ['複数の国', 'company_country_codes[]=JP&company_country_codes[]=CA', [$base->id, $cloud->id, $mobile->id]],
            ['複数の勤務形態', 'remote_types[]=' . RemoteType::OfficeMonthly->value . '&remote_types[]=' . RemoteType::Other->value, [$cloud->id, $mobile->id]],
            ['複数の契約形態', 'contract_types[]=' . ContractType::FullTime->value . '&contract_types[]=' . ContractType::Freelance->value, [$cloud->id, $mobile->id]],
            ['複数のタグ', "tags[]={$go}&tags[]={$react}", [$cloud->id, $mobile->id]],
            ['異なる条件はすべてに一致', 'categories[]=' . Category::Cloud->value . '&categories[]=' . Category::Mobile->value . "&company_country_codes[]=JP&tags[]={$go}&tags[]={$react}", [$mobile->id]],
            ['すべてに一致する求人がない', 'categories[]=' . Category::Cloud->value . "&tags[]={$react}", []],
        ]);
    }

    /**
     * キーワードが題名と仕事内容の部分一致になり、記号がワイルドカードにならないことを確かめる。
     */
    private function assertKeyword(): void
    {
        JobPosting::query()->delete();

        $title = $this->createPosting([], ['title' => 'Laravel エンジニア']);
        $description = $this->createPosting([], ['description' => '主に laravel を使う', 'category' => Category::Cloud]);
        $percent = $this->createPosting([], ['title' => '達成率100%']);
        $underscore = $this->createPosting([], ['description' => 'snake_case']);
        $mark = $this->createPosting([], ['title' => '急募!']);
        $zero = $this->createPosting([], ['title' => 'Web 3.0']);

        $this->assertFiltered([
            ['題名と仕事内容の部分一致', 'q=aravel', [$title->id, $description->id]],
            ['キーワードと他の条件はすべてに一致', 'q=aravel&categories[]=' . Category::Cloud->value, [$description->id]],
            ['% はそのままの文字', 'q=' . urlencode('%'), [$percent->id]],
            ['_ はそのままの文字', 'q=_', [$underscore->id]],
            ['! はそのままの文字', 'q=' . urlencode('!'), [$mark->id]],
            ['0 もキーワードになる', 'q=0', [$percent->id, $zero->id]],
        ]);
    }

    /**
     * 並び順を確かめる。報酬順は会員だけが使える。
     */
    private function assertSortOrders(): void
    {
        JobPosting::query()->delete();

        $middle = $this->createPosting([], ['published_on' => '2023-07-02', 'salary_min' => 300000, 'salary_max' => 700000]);
        $none = $this->createPosting([], ['published_on' => '2023-07-03', 'salary_min' => null, 'salary_max' => null]);
        $high = $this->createPosting([], ['published_on' => '2023-07-01', 'salary_min' => 400000, 'salary_max' => 900000]);
        $low = $this->createPosting([], ['published_on' => '2023-07-02', 'salary_min' => 200000, 'salary_max' => 500000]);
        $member = $this->bearer($this->createMember([], 'sort@example.com'));

        $newest = [$none->id, $low->id, $middle->id, $high->id];
        $orders = [
            '' => $newest,
            'sort=new' => $newest,
            'sort=high' => [$high->id, $middle->id, $low->id, $none->id],
            'sort=low' => [$low->id, $middle->id, $high->id, $none->id],
        ];

        /** 並び順を足したときに、検証が受け付けることと並びの確認が漏れないようにする */
        $this->assertEqualsCanonicalizing(
            array_map(fn (string $value) => "sort={$value}", JobSort::values()),
            array_values(array_filter(array_keys($orders))),
            'JobSort のすべての値の並びを確かめる'
        );

        foreach ($orders as $query => $expected) {
            $response = $this->send('GET', "/api/jobs?{$query}", $member);
            $this->assertStatusCode(200, $response, "会員の並び順 {$query}（ステータス）");
            $this->assertSame($expected, array_column($response->json('data'), 'id'), "会員の並び順 {$query}");
        }

        $response = $this->send('GET', '/api/jobs?sort=new');
        $this->assertStatusCode(200, $response, '非会員も新着順は指定できる');
        $this->assertSame($newest, array_column($response->json('data'), 'id'), '非会員の新着順');

        foreach (array_diff(JobSort::values(), [JobSort::New->value]) as $sort) {
            foreach (['非会員' => [], '無効なトークン' => ['Authorization' => 'Bearer invalid']] as $viewer => $headers) {
                $response = $this->send('GET', "/api/jobs?sort={$sort}", $headers);
                $this->assertValidationErrors(['sort'], $response, "{$viewer}の sort={$sort} を拒否する");
                $this->assertStringContainsString('会員だけが使えます', $response->json('errors.sort.0'), '拒否の理由が分かる文言を返す');
            }
        }
    }

    /**
     * 件数は求められたときだけ返し、検索条件に関係なくすべての求人を数える。
     */
    private function assertFacets(): void
    {
        JobPosting::query()->delete();

        $empty = ['categories' => [], 'company_country_codes' => [], 'remote_types' => [], 'contract_types' => [], 'tags' => []];
        $response = $this->send('GET', '/api/jobs?facets=1');
        $this->assertStatusCode(200, $response, '求人が0件の件数を取得できる');
        $this->assertSameJson($empty, $response->json('meta.facets'), '求人が0件なら選択肢はない');

        $this->createPosting(['php', 'go']);
        $this->createPosting(['php']);
        $this->createPosting([], [
            'category' => Category::Cloud,
            'company_id' => $this->fixtures['otherCompany']->id,
            'remote_type' => RemoteType::OfficeMonthly,
            'contract_type' => ContractType::FullTime,
        ]);

        foreach (['', '?facets=0', '?facets=false'] as $query) {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $response = $this->send('GET', "/api/jobs{$query}");
            $queries = array_column(DB::getQueryLog(), 'query');
            DB::disableQueryLog();
            $this->assertStatusCode(200, $response, "件数を求めない一覧 {$query}（ステータス）");
            $this->assertArrayNotHasKey('facets', $response->json('meta'), "件数を求めなければキーごと返さない {$query}");
            $this->assertSame(
                [],
                array_values(array_filter($queries, fn ($sql) => str_contains($sql, 'facet_value'))),
                "件数を求めなければ数えない {$query}"
            );
        }

        $response = $this->send('GET', '/api/jobs?facets=true');
        $this->assertStatusCode(200, $response, 'facets=true を受け付ける');
        $this->assertArrayHasKey('facets', $response->json('meta'), 'facets=true なら件数を返す');

        /** yes や on は Laravel の boolean() と同じく真と読むため、真偽のどちらとも読めない値で確かめる */
        $this->assertValidationErrors(['facets'], $this->send('GET', '/api/jobs?facets=abc'), '真偽値として読めない facets を拒否する');

        $response = $this->send('GET', '/api/jobs?facets=1&categories[]=' . Category::Cloud->value);
        $this->assertStatusCode(200, $response, '条件を指定して件数を取得できる');
        $this->assertSame(1, $response->json('meta.total'), '一覧は条件で絞る');
        $this->assertSameJson([
            'categories' => [['id' => Category::Backend->value, 'count' => 2], ['id' => Category::Cloud->value, 'count' => 1]],
            'company_country_codes' => [['code' => 'CA', 'count' => 1], ['code' => 'JP', 'count' => 2]],
            'remote_types' => [['id' => RemoteType::FullRemote->value, 'count' => 2], ['id' => RemoteType::OfficeMonthly->value, 'count' => 1]],
            'contract_types' => [['id' => ContractType::Outsourcing->value, 'count' => 2], ['id' => ContractType::FullTime->value, 'count' => 1]],
            'tags' => [
                ['id' => $this->fixtures['php']->id, 'name' => $this->fixtures['php']->name, 'count' => 2],
                ['id' => $this->fixtures['go']->id, 'name' => $this->fixtures['go']->name, 'count' => 1],
            ],
        ], $response->json('meta.facets'), '件数は条件に関係なく数える');

        $this->assertSelectedFacetsRemain();
    }

    /**
     * 選択中のタグと国は、該当が0件でも選択を外せるように、件数0で選択肢に残る。
     * 選択していない0件の値は含めない。
     */
    private function assertSelectedFacetsRemain(): void
    {
        /** どの求人にも使われていないタグと国。それぞれ2つ作り、片方だけを選ぶ */
        $unused = $this->fixtures['react'];
        Tag::factory()->create(['name' => '未選択のタグ']);
        Country::factory()->create(['code' => 'US', 'name' => 'アメリカ合衆国']);
        Country::factory()->create(['code' => 'GB', 'name' => 'イギリス']);
        $php = $this->fixtures['php'];
        $go = $this->fixtures['go'];

        $response = $this->send('GET', "/api/jobs?facets=1&tags[]={$unused->id}");
        $this->assertStatusCode(200, $response, '該当のないタグで絞って件数を取得できる');
        $this->assertSame(0, $response->json('meta.total'), '該当のないタグでは一覧が空');
        $this->assertSameJson([
            ['id' => $php->id, 'name' => $php->name, 'count' => 2],
            ['id' => $go->id, 'name' => $go->name, 'count' => 1],
            ['id' => $unused->id, 'name' => $unused->name, 'count' => 0],
        ], $response->json('meta.facets.tags'), '選択中のタグは名前を付けて件数0で残し、選択していない0件のタグは含めない');
        $this->assertSameJson(
            [['code' => 'CA', 'count' => 1], ['code' => 'JP', 'count' => 2]],
            $response->json('meta.facets.company_country_codes'),
            '選択していない0件の国は含めない'
        );

        $response = $this->send('GET', '/api/jobs?facets=1&company_country_codes[]=US&company_country_codes[]=JP');
        $this->assertStatusCode(200, $response, '該当のない国を選んで件数を取得できる');
        $this->assertSameJson(
            [['code' => 'CA', 'count' => 1], ['code' => 'JP', 'count' => 2], ['code' => 'US', 'count' => 0]],
            $response->json('meta.facets.company_country_codes'),
            '選択中の国は件数0で残し、件数のある国の件数は変えない'
        );
        $this->assertSame([$php->id, $go->id], array_column($response->json('meta.facets.tags'), 'id'), '選択していない0件のタグは含めない');
    }

    /**
     * @param array<int, array{string, string, int[]}> $cases 説明、クエリ文字列、返る求人の ID
     */
    private function assertFiltered(array $cases): void
    {
        foreach ($cases as [$condition, $query, $expected]) {
            $response = $this->send('GET', "/api/jobs?{$query}");
            $this->assertStatusCode(200, $response, "{$condition}（ステータス）");
            $this->assertEqualsCanonicalizing($expected, array_column($response->json('data'), 'id'), $condition);
        }
    }

    #[Test]
    public function show(): void
    {
        $posting = $this->createPosting(['php']);
        $guestPosting = Arr::except($this->expectedPosting($posting, ['php']), 'salary');

        $this->assertResponse(200, ['data' => $guestPosting + ['related_jobs' => []]], $this->send('GET', "/api/jobs/{$posting->id}"), '非会員の詳細の本文全体（報酬と URL は含まない）');

        $related = $this->createPosting(['php']);
        $this->createPosting(['go']);
        $guestBody = ['data' => $guestPosting + ['related_jobs' => [Arr::except($this->expectedPosting($related, ['php']), 'salary')]]];

        $this->assertResponse(
            200,
            ['data' => $this->expectedPosting($posting, ['php']) + [
                'url' => 'https://example.com/jobs/1',
                'related_jobs' => [$this->expectedPosting($related, ['php'])],
            ]],
            $this->send('GET', "/api/jobs/{$posting->id}", $this->bearer($this->createMember())),
            '会員の詳細の本文全体（報酬、URL、同じタグの関連求人を含む）'
        );
        $this->assertResponse(200, $guestBody, $this->send('GET', "/api/jobs/{$posting->id}"), '非会員の関連求人がある詳細の本文全体（どの求人も報酬を含まない）');

        DB::enableQueryLog();
        $response = $this->send('GET', "/api/jobs/{$posting->id}", ['Authorization' => 'Bearer invalid']);
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();
        $this->assertResponse(200, $guestBody, $response, '無効なトークンには非会員と同じ本文全体を返す');
        $this->assertCount(
            1,
            array_filter($queries, fn ($query) => str_contains($query, 'personal_access_tokens')),
            '無効なトークンの検索は1回だけ'
        );

        for ($i = 0; $i < 4; $i++) {
            $this->createPosting(['php']);
        }

        $response = $this->send('GET', "/api/jobs/{$posting->id}");
        $this->assertStatusCode(200, $response, '関連求人が5件ある詳細を取得できる');
        $this->assertCount(4, $response->json('data.related_jobs'), '関連求人は4件まで');
        $this->assertNotContains($posting->id, array_column($response->json('data.related_jobs'), 'id'), '関連求人に自身を含めない');

        $undated = $this->createPosting([], ['published_on' => null]);
        $this->assertNull($this->send('GET', "/api/jobs/{$undated->id}")->json('data.published_on'), '公開日がなければ null');

        $this->assertStatusCode(404, $this->send('GET', '/api/jobs/999'), '非会員に、存在しない求人は404');
        $this->assertStatusCode(404, $this->send('GET', '/api/jobs/999', $this->bearer($this->createMember([], 'other@example.com'))), '会員に、存在しない求人は404');
    }
}
