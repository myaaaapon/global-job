<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /api/jobs と GET /api/jobs/{id}。どちらも認証なしで呼べる。
 *
 * 項目の全体は認証ありで確認する。非会員に返す項目を固定するのは
 * current-behavior-12 グループのテストだけにして、#12 で直すとそこだけが失敗するようにする。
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
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('per_page', 10)
            ->assertJsonPath('total', 1);
    }

    public function test_guest_gets_job_list(): void
    {
        $item = $this->createItem(['php']);

        $this->getJson('/api/jobs')
            ->assertOk()
            ->assertJsonPath('data.0.id', $item->id)
            ->assertJsonPath('data.0.title', $item->title)
            ->assertJsonPath('total', 1);
    }

    public function test_job_list_without_jobs_is_empty_not_404(): void
    {
        $this->getJson('/api/jobs')
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('total', 0);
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
        $this->getJson('/api/jobs?limit=30')->assertOk()->assertJsonCount(11, 'data')->assertJsonPath('per_page', 30);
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
            ->assertExactJson(array_merge($this->expectedItem($item, ['php']), [
                'url' => 'https://example.com/jobs/1',
                'relate' => [$this->expectedItem($related, ['php'])],
            ]));
    }

    public function test_guest_gets_job_detail(): void
    {
        $item = $this->createItem(['php']);

        $this->getJson("/api/jobs/{$item->id}")
            ->assertOk()
            ->assertJsonPath('id', $item->id)
            ->assertJsonPath('title', $item->title);
    }

    public function test_job_detail_limits_related_jobs_to_4(): void
    {
        $item = $this->createItem(['php']);
        for ($i = 0; $i < 5; $i++) {
            $this->createItem(['php']);
        }

        $response = $this->getJson("/api/jobs/{$item->id}")->assertOk()->assertJsonCount(4, 'relate');

        $this->assertNotContains($item->id, array_column($response->json('relate'), 'id'));
    }

    public function test_missing_job_returns_404(): void
    {
        $this->getJson('/api/jobs/999')->assertNotFound();

        $this->getJson('/api/jobs/999', $this->bearer($this->createMember()))->assertNotFound();
    }

    /**
     * 現状の挙動を固定した。仕様と違う（非会員は報酬を見られない）。#12 で直す。
     *
     * @group current-behavior-12
     */
    public function test_current_behavior_guest_receives_price_in_job_list(): void
    {
        $this->createItem(['php']);

        $this->getJson('/api/jobs')->assertOk()->assertJsonPath('data.0.price', '50万円/月');
    }

    /**
     * 現状の挙動を固定した。仕様と違う（非会員は報酬と求人元 URL を見られない）。#12 で直す。
     *
     * @group current-behavior-12
     */
    public function test_current_behavior_guest_receives_price_and_url_in_job_detail(): void
    {
        $item = $this->createItem(['php']);

        $this->getJson("/api/jobs/{$item->id}")
            ->assertOk()
            ->assertJsonPath('price', '50万円/月')
            ->assertJsonPath('url', 'https://example.com/jobs/1');
    }

    /**
     * 現状の挙動を固定した。仕様と違う（非会員は報酬を見られない）。#12 で直す。
     *
     * @group current-behavior-12
     */
    public function test_current_behavior_guest_receives_price_in_related_jobs(): void
    {
        $item = $this->createItem(['php']);
        $this->createItem(['php']);

        $this->getJson("/api/jobs/{$item->id}")->assertOk()->assertJsonPath('relate.0.price', '50万円/月');
    }

    private function assertJobIds(array $expected, string $query): void
    {
        $response = $this->getJson("/api/jobs?{$query}")->assertOk();

        $this->assertEqualsCanonicalizing($expected, array_column($response->json('data'), 'id'), $query);
    }
}
