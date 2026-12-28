<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * JobController のメソッドと同じ名前のテストを1つずつ置く。どちらの API も認証なしで呼べる。
 *
 * 非会員には報酬と求人元 URL を返さない。
 */
class JobControllerTest extends TestCase
{
    use CreatesTestData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createMasters();
    }

    /** @test */
    public function index(): void
    {
        $response = $this->send('GET', '/api/jobs');
        $this->assertStatusCode(200, $response, '求人が0件でも404にしない');
        $this->assertSame([], $response->json('data'), '求人が0件なら一覧は空');
        $this->assertSame(0, $response->json('meta.total'), '求人が0件なら総件数は0');

        $base = $this->createItem(['php']);

        $response = $this->send('GET', '/api/jobs');
        $this->assertStatusCode(200, $response, '非会員も一覧を取得できる');
        $this->assertSameJson([Arr::except($this->expectedItem($base, ['php']), 'price')], $response->json('data'), '非会員の一覧の内容（全項目を比べる。報酬は含まない）');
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
        $this->assertSameJson([$this->expectedItem($base, ['php'])], $response->json('data'), '会員の一覧の内容（全項目を比べる。報酬を含む）');
        $this->assertSame(1, $response->json('meta.current_page'), '指定がなければ1ページ目');
        $this->assertSame(10, $response->json('meta.per_page'), '指定がなければ10件ずつ');
        $this->assertSame(1, $response->json('meta.total'), '会員の一覧の総件数');

        $category = $this->createItem(['php'], ['category_id' => $this->master['otherCategory']->id]);
        $country = $this->createItem(['php'], ['company_id' => $this->master['otherCompany']->id]);
        $remote = $this->createItem(['php'], ['remote_id' => $this->master['otherRemote']->id]);
        $tag = $this->createItem(['go']);
        $all = [$base->id, $category->id, $country->id, $remote->id, $tag->id];
        $filters = [
            ['カテゴリで絞り込む', 'category_id=' . $this->master['otherCategory']->id, [$category->id]],
            ['国で絞り込む', 'country_id=' . $this->master['otherCompany']->country_id, [$country->id]],
            ['勤務形態で絞り込む', 'remote_id=' . $this->master['otherRemote']->id, [$remote->id]],
            ['タグで絞り込む', 'tag[0][id]=' . $this->master['go']->id, [$tag->id]],
            ['複数のタグはいずれかに一致', 'tag[0][id]=' . $this->master['php']->id . '&tag[1][id]=' . $this->master['go']->id, $all],
        ];

        foreach ($filters as [$condition, $query, $expected]) {
            $response = $this->send('GET', "/api/jobs?{$query}");
            $this->assertStatusCode(200, $response, "{$condition}（ステータス）");
            $this->assertEqualsCanonicalizing($expected, array_column($response->json('data'), 'id'), $condition);
        }

        for ($i = count($all); $i < 11; $i++) {
            $this->createItem();
        }

        $response = $this->send('GET', '/api/jobs');
        $this->assertStatusCode(200, $response, '11件ある一覧を取得できる');
        $this->assertCount(10, $response->json('data'), '指定がなければ10件で区切る');

        $response = $this->send('GET', '/api/jobs?limit=30');
        $this->assertStatusCode(200, $response, 'limit=30 を受け付ける');
        $this->assertCount(11, $response->json('data'), 'limit=30 なら11件すべて返す');
        $this->assertSame(30, $response->json('meta.per_page'), 'limit が per_page になる');

        $response = $this->send('GET', '/api/jobs?limit=20&category_id=999&country_id=999&remote_id=999&tag[0][id]=999');
        $this->assertValidationErrors(['limit', 'category_id', 'country_id', 'remote_id', 'tag.0.id'], $response, '不正な検索条件を拒否する');
        $this->assertSame('入力エラーが発生しました。', $response->json('message'), '入力エラーのメッセージ');

        $id = $this->master['php']->id;
        $this->assertValidationErrors(['tag.0.id', 'tag.1.id'], $this->send('GET', "/api/jobs?tag[0][id]={$id}&tag[1][id]={$id}"), '重複したタグを拒否する');
    }

    /** @test */
    public function show(): void
    {
        $item = $this->createItem(['php']);
        $guestItem = Arr::except($this->expectedItem($item, ['php']), 'price');

        $this->assertResponse(200, ['data' => $guestItem + ['relate' => []]], $this->send('GET', "/api/jobs/{$item->id}"), '非会員の詳細の本文全体（報酬と URL は含まない）');

        $related = $this->createItem(['php']);
        $this->createItem(['go']);
        $guestBody = ['data' => $guestItem + ['relate' => [Arr::except($this->expectedItem($related, ['php']), 'price')]]];

        $this->assertResponse(
            200,
            ['data' => $this->expectedItem($item, ['php']) + [
                'url' => 'https://example.com/jobs/1',
                'relate' => [$this->expectedItem($related, ['php'])],
            ]],
            $this->send('GET', "/api/jobs/{$item->id}", $this->bearer($this->createMember())),
            '会員の詳細の本文全体（報酬、URL、同じタグの関連求人を含む）'
        );
        $this->assertResponse(200, $guestBody, $this->send('GET', "/api/jobs/{$item->id}"), '非会員の関連求人がある詳細の本文全体（どの求人も報酬を含まない）');

        DB::enableQueryLog();
        $response = $this->send('GET', "/api/jobs/{$item->id}", ['Authorization' => 'Bearer invalid']);
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();
        $this->assertResponse(200, $guestBody, $response, '無効なトークンには非会員と同じ本文全体を返す');
        $this->assertCount(
            1,
            array_filter($queries, fn ($query) => str_contains($query, 'personal_access_tokens')),
            '無効なトークンの検索は1回だけ'
        );

        for ($i = 0; $i < 4; $i++) {
            $this->createItem(['php']);
        }

        $response = $this->send('GET', "/api/jobs/{$item->id}");
        $this->assertStatusCode(200, $response, '関連求人が5件ある詳細を取得できる');
        $this->assertCount(4, $response->json('data.relate'), '関連求人は4件まで');
        $this->assertNotContains($item->id, array_column($response->json('data.relate'), 'id'), '関連求人に自身を含めない');

        $this->assertStatusCode(404, $this->send('GET', '/api/jobs/999'), '非会員に、存在しない求人は404');
        $this->assertStatusCode(404, $this->send('GET', '/api/jobs/999', $this->bearer($this->createMember([], 'other@example.com'))), '会員に、存在しない求人は404');
    }
}
