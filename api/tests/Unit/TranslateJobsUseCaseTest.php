<?php

namespace Tests\Unit;

use App\Application\UseCases\TranslateJobsUseCase;
use App\Domain\Entities\HtmlTag;
use App\Domain\Entities\Job;
use App\Domain\Repositories\TranslationRepositoryInterface;
use App\Domain\Services\TranslatorInterface;
use App\Domain\Services\TranslatorUnavailableException;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class TranslateJobsUseCaseTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private $repository;

    private $translator;

    private $useCase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = Mockery::mock(TranslationRepositoryInterface::class);
        $this->translator = Mockery::mock(TranslatorInterface::class);
        $this->useCase = new TranslateJobsUseCase($this->repository, $this->translator);
    }

    private function htmlTag(int $id): HtmlTag
    {
        $htmlTag = new HtmlTag();
        $htmlTag->id = $id;
        $htmlTag->setRelation('job', new Job(['content' => "content{$id}"]));

        return $htmlTag;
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
        $this->repository->shouldReceive('getUntranslated')->with(5)->andReturn(collect([$this->htmlTag(1)]));
        $this->translator->shouldReceive('translate')->with('content1')->andReturn($this->response([
            'title' => str_repeat('あ', 255),
            'body' => '<script>x</script><p>本文</p>',
            'price' => 500000,
            'published_at' => '2023-02-30',
            'image_url' => 'javascript:alert(1)',
            'tag' => ['PHP', 'PHP', '', null, 'Go'],
        ]));
        $this->repository->shouldReceive('save')->once()->with(1, Mockery::on(function (array $translation) {
            return $translation === [
                'title' => str_repeat('あ', 255),
                'body' => 'x本文',
                'company_name' => 'ABC',
                'company_country_name' => '日本',
                'company_address' => '記載なし',
                'price' => '500000',
                'category_name' => 'その他',
                'contract_type_name' => 'その他',
                'remote_name' => 'その他',
                'published_at' => null,
                'image_url' => null,
                'tags' => ['PHP', 'Go'],
            ];
        }));

        $this->assertSame(['translated' => 1, 'failed' => 0], $this->useCase->translate(5));
    }

    /**
     * @dataProvider unusableResponses
     */
    public function test_unusable_response_is_marked_as_failed(?array $response, string $reason): void
    {
        $this->repository->shouldReceive('getUntranslated')->andReturn(collect([$this->htmlTag(1)]));
        $this->repository->shouldReceive('companyExists')->andReturn(false);
        $this->translator->shouldReceive('translate')->andReturn($response);
        $this->repository->shouldReceive('markFailed')->once()->with(1, $reason);
        $this->repository->shouldNotReceive('save');

        $this->assertSame(['translated' => 0, 'failed' => 1], $this->useCase->translate(10));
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
        $this->repository->shouldReceive('getUntranslated')->andReturn(collect([$this->htmlTag(1)]));
        $this->repository->shouldReceive('companyExists')->with('ABC')->andReturn(true);
        $this->translator->shouldReceive('translate')->andReturn($this->response(['company_country_name' => null]));
        $this->repository->shouldReceive('save')->once();

        $this->assertSame(['translated' => 1, 'failed' => 0], $this->useCase->translate(10));
    }

    public function test_service_error_stops_without_marking(): void
    {
        $this->repository->shouldReceive('getUntranslated')->andReturn(collect([$this->htmlTag(1), $this->htmlTag(2)]));
        $this->translator->shouldReceive('translate')->once()->andThrow(new TranslatorUnavailableException('error'));
        $this->repository->shouldNotReceive('markFailed');
        $this->repository->shouldNotReceive('save');

        $this->expectException(TranslatorUnavailableException::class);

        $this->useCase->translate(10);
    }
}
