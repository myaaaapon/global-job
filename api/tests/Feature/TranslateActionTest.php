<?php

namespace Tests\Feature;

use App\Actions\Job\TranslateAction;
use App\Models\Company;
use App\Models\Country;
use App\Models\HtmlTag;
use App\Models\Item;
use App\Models\Job;
use App\Models\Language;
use App\Models\Site;
use App\Services\TranslatorInterface;
use App\Services\TranslatorUnavailableException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * 翻訳サービスだけを置き換え、保存した内容は DB で確かめる。
 */
class TranslateActionTest extends TestCase
{
    use RefreshDatabase;

    private MockInterface $translator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->translator = $this->mock(TranslatorInterface::class);
    }

    private function htmlTag(int $number): HtmlTag
    {
        $site = Site::firstOrCreate(['name' => 'Example'], ['home_url' => 'https://example.com/']);
        $job = Job::create(['site_id' => $site->id, 'url' => "https://example.com/{$number}", 'content' => "content{$number}"]);
        $language = Language::firstOrCreate(['name' => '日本語']);

        return HtmlTag::create(['job_id' => $job->id, 'title' => 'title', 'body' => 'body', 'language_id' => $language->id]);
    }

    private function translate(int $limit): array
    {
        return $this->app->make(TranslateAction::class)($limit);
    }

    private function response(array $overrides = []): array
    {
        return array_merge([
            'title' => '題名',
            'body' => '本文',
            'company_name' => 'ABC',
            'company_country_name' => '日本',
        ], $overrides);
    }

    public function test_values_are_normalized_before_saving(): void
    {
        $htmlTag = $this->htmlTag(1);
        $this->translator->shouldReceive('translate')->with('content1')->andReturn($this->response([
            'title' => str_repeat('あ', 255),
            'body' => '<script>x</script><p>本文</p>',
            'price' => 500000,
            'published_at' => '2023-02-30',
            'image_url' => 'javascript:alert(1)',
            'tag' => ['PHP', 'PHP', '', null, 'Go'],
        ]));

        $this->assertSame(['translated' => 1, 'failed' => 0], $this->translate(5));

        $item = Item::sole();
        $this->assertSame($htmlTag->id, (int) $item->html_tag_id);
        $this->assertSame(str_repeat('あ', 255), $item->title);
        $this->assertSame('x本文', $item->body);
        $this->assertSame('ABC', $item->company->name);
        $this->assertSame('日本', $item->company->country->name);
        $this->assertSame('記載なし', $item->company->address);
        $this->assertSame('500000', $item->price);
        $this->assertSame('その他', $item->category->name);
        $this->assertSame('その他', $item->contractType->name);
        $this->assertSame('その他', $item->remote->name);
        $this->assertNull($item->published_at);
        $this->assertNull($item->image_url);
        $this->assertSame(['PHP', 'Go'], $item->itemTags->map->tag->pluck('name')->all());
    }

    /**
     * @dataProvider unusableResponses
     */
    public function test_unusable_response_is_marked_as_failed(?array $response, string $reason): void
    {
        $htmlTag = $this->htmlTag(1);
        $this->translator->shouldReceive('translate')->andReturn($response);

        $this->assertSame(['translated' => 0, 'failed' => 1], $this->translate(10));

        $this->assertNotNull($htmlTag->fresh()->translation_failed_at);
        $this->assertSame($reason, $htmlTag->fresh()->translation_failed_reason);
        $this->assertSame(0, Item::count());
    }

    public function unusableResponses(): array
    {
        $base = ['title' => '題名', 'body' => '本文', 'company_name' => 'ABC', 'company_country_name' => '日本'];

        return [
            'not json' => [null, 'no_result'],
            'no title' => [array_merge($base, ['title' => null]), 'missing_required'],
            'no body' => [array_merge($base, ['body' => '']), 'missing_required'],
            'no company' => [array_merge($base, ['company_name' => ['ABC']]), 'unexpected_shape'],
            'no country for new company' => [array_merge($base, ['company_country_name' => null]), 'no_country'],
        ];
    }

    public function test_country_is_not_required_for_existing_company(): void
    {
        $this->htmlTag(1);
        $country = Country::create(['name' => '日本']);
        Company::create(['name' => 'ABC', 'address' => 'Tokyo', 'country_id' => $country->id]);
        $this->translator->shouldReceive('translate')->andReturn($this->response(['company_country_name' => null]));

        $this->assertSame(['translated' => 1, 'failed' => 0], $this->translate(10));

        $this->assertSame(1, Item::count());
    }

    public function test_service_error_stops_without_marking(): void
    {
        $this->htmlTag(1);
        $this->htmlTag(2);
        $this->translator->shouldReceive('translate')->once()->andThrow(new TranslatorUnavailableException('error'));

        try {
            $this->translate(10);
            $this->fail('例外が投げられていない');
        } catch (TranslatorUnavailableException $e) {
            $this->assertSame('error', $e->getMessage());
        }

        $this->assertSame(0, HtmlTag::whereNotNull('translation_failed_at')->count());
        $this->assertSame(0, Item::count());
    }
}
