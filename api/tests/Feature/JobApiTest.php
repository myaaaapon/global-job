<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * GET /api/jobs と GET /api/jobs/{id}。どちらも認証なしで呼べる。
 *
 * 非会員には報酬と求人元 URL を返さない。
 */
class JobApiTest extends TestCase
{
    use CreatesTestData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createMasters();
    }

    public function test_member_gets_paginated_job_list(): void
    {
        $item = $this->createItem(['php']);

        $this->getJson('/api/jobs', $this->bearer($this->createMember()))
            ->assertOk()
            ->assertJsonPath('data', [$this->expectedItem($item, ['php'])])
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.total', 1);
    }

    public function test_guest_gets_job_list(): void
    {
        $item = $this->createItem(['php']);

        $this->getJson('/api/jobs')
            ->assertOk()
            ->assertJsonPath('data.0.id', $item->id)
            ->assertJsonPath('data.0.title', $item->title)
            ->assertJsonPath('meta.total', 1);
    }

    public function test_job_list_without_jobs_is_empty_not_404(): void
    {
        $this->getJson('/api/jobs')
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0);
    }

    public function test_job_list_is_filtered_by_each_condition(): void
    {
        $base = $this->createItem(['php']);
        $category = $this->createItem(['php'], ['category_id' => $this->master['otherCategory']->id]);
        $country = $this->createItem(['php'], ['company_id' => $this->master['otherCompany']->id]);
        $remote = $this->createItem(['php'], ['remote_id' => $this->master['otherRemote']->id]);
        $tag = $this->createItem(['go']);

        $this->assertJobIds([$category->id], 'category_id=' . $this->master['otherCategory']->id);
        $this->assertJobIds([$country->id], 'country_id=' . $this->master['otherCompany']->country_id);
        $this->assertJobIds([$remote->id], 'remote_id=' . $this->master['otherRemote']->id);
        $this->assertJobIds([$tag->id], 'tag[0][id]=' . $this->master['go']->id);
        $this->assertJobIds(
            [$base->id, $category->id, $country->id, $remote->id, $tag->id],
            'tag[0][id]=' . $this->master['php']->id . '&tag[1][id]=' . $this->master['go']->id
        );
    }

    public function test_job_list_limit_accepts_30(): void
    {
        for ($i = 0; $i < 11; $i++) {
            $this->createItem();
        }

        $this->getJson('/api/jobs')->assertOk()->assertJsonCount(10, 'data');
        $this->getJson('/api/jobs?limit=30')->assertOk()->assertJsonCount(11, 'data')->assertJsonPath('meta.per_page', 30);
    }

    public function test_job_list_rejects_invalid_conditions(): void
    {
        $this->getJson('/api/jobs?limit=20&category_id=999&country_id=999&remote_id=999&tag[0][id]=999')
            ->assertStatus(422)
            ->assertJsonPath('message', '入力エラーが発生しました。')
            ->assertJsonValidationErrors(['limit', 'category_id', 'country_id', 'remote_id', 'tag.0.id']);
    }

    public function test_job_list_rejects_duplicate_tags(): void
    {
        $id = $this->master['php']->id;

        $this->getJson("/api/jobs?tag[0][id]={$id}&tag[1][id]={$id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tag.0.id', 'tag.1.id']);
    }

    public function test_member_gets_job_detail(): void
    {
        $item = $this->createItem(['php']);
        $related = $this->createItem(['php']);
        $this->createItem(['go']);

        $this->getJson("/api/jobs/{$item->id}", $this->bearer($this->createMember()))
            ->assertOk()
            ->assertExactJson(['data' => array_merge($this->expectedItem($item, ['php']), [
                'url' => 'https://example.com/jobs/1',
                'relate' => [$this->expectedItem($related, ['php'])],
            ])]);
    }

    public function test_guest_gets_job_detail(): void
    {
        $item = $this->createItem(['php']);

        $this->getJson("/api/jobs/{$item->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $item->id)
            ->assertJsonPath('data.title', $item->title);
    }

    public function test_job_detail_limits_related_jobs_to_4(): void
    {
        $item = $this->createItem(['php']);
        for ($i = 0; $i < 5; $i++) {
            $this->createItem(['php']);
        }

        $response = $this->getJson("/api/jobs/{$item->id}")->assertOk()->assertJsonCount(4, 'data.relate');

        $this->assertNotContains($item->id, array_column($response->json('data.relate'), 'id'));
    }

    public function test_missing_job_returns_404(): void
    {
        $this->getJson('/api/jobs/999')->assertNotFound();

        $this->getJson('/api/jobs/999', $this->bearer($this->createMember()))->assertNotFound();
    }

    public function test_guest_does_not_receive_price_in_job_list(): void
    {
        $item = $this->createItem(['php']);

        $this->getJson('/api/jobs')
            ->assertOk()
            ->assertJsonPath('data', [Arr::except($this->expectedItem($item, ['php']), 'price')]);
    }

    public function test_guest_does_not_receive_price_and_url_in_job_detail(): void
    {
        $item = $this->createItem(['php']);

        $this->getJson("/api/jobs/{$item->id}")
            ->assertOk()
            ->assertExactJson(['data' => array_merge(Arr::except($this->expectedItem($item, ['php']), 'price'), [
                'relate' => [],
            ])]);
    }

    public function test_guest_does_not_receive_price_in_related_jobs(): void
    {
        $item = $this->createItem(['php']);
        $related = $this->createItem(['php']);

        $this->getJson("/api/jobs/{$item->id}")
            ->assertOk()
            ->assertJsonPath('data.relate', [Arr::except($this->expectedItem($related, ['php']), 'price')]);
    }

    public function test_invalid_token_is_treated_as_guest_and_looked_up_once(): void
    {
        $item = $this->createItem(['php']);
        $this->createItem(['php']);
        DB::enableQueryLog();

        $response = $this->getJson("/api/jobs/{$item->id}", ['Authorization' => 'Bearer invalid'])
            ->assertOk()
            ->assertJsonMissing(['price' => '50万円/月'])
            ->assertJsonMissing(['url' => 'https://example.com/jobs/1']);

        $this->assertCount(1, $response->json('data.relate'));
        $this->assertCount(1, array_filter(
            array_column(DB::getQueryLog(), 'query'),
            fn ($query) => str_contains($query, 'personal_access_tokens')
        ));
    }

    public function test_job_list_uses_links_and_meta_for_pagination(): void
    {
        $this->createItem();

        $response = $this->getJson('/api/jobs')->assertOk();

        $this->assertEqualsCanonicalizing(['data', 'links', 'meta'], array_keys($response->json()));
        $this->assertEqualsCanonicalizing(['first', 'last', 'prev', 'next'], array_keys($response->json('links')));
        $this->assertEqualsCanonicalizing(
            ['current_page', 'from', 'last_page', 'links', 'path', 'per_page', 'to', 'total'],
            array_keys($response->json('meta'))
        );
    }

    private function assertJobIds(array $expected, string $query): void
    {
        $response = $this->getJson("/api/jobs?{$query}")->assertOk();

        $this->assertEqualsCanonicalizing($expected, array_column($response->json('data'), 'id'), $query);
    }
}
