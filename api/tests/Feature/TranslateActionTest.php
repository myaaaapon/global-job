<?php

namespace Tests\Feature;

use App\Actions\Job\TranslateAction;
use App\Enums\ContractType;
use App\Enums\RemoteType;
use App\Models\Company;
use App\Models\Country;
use App\Models\JobImport;
use App\Models\JobPosting;
use App\Services\TranslatorInterface;
use App\Services\TranslatorUnavailableException;
use Database\Factories\JobImportFactory;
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

    private function translate(int $limit): array
    {
        return $this->app->make(TranslateAction::class)($limit);
    }

    private function response(array $overrides = []): array
    {
        return array_merge(['title' => '題名', 'description' => '本文'], $overrides);
    }

    public function test_only_title_and_description_are_sent_to_translator(): void
    {
        JobImport::factory()->create();
        $this->translator->shouldReceive('translate')->once()
            ->with("Software Engineer\n\nDevelop and maintain web applications.", [])
            ->andReturn($this->response());

        $this->assertSame(['translated' => 1, 'failed' => 0, 'rejected_categories' => 0, 'rejected_tags' => 0], $this->translate(5));
    }

    public function test_structured_values_are_taken_from_payload(): void
    {
        JobImport::factory()->create();
        $this->translator->shouldReceive('translate')->andReturn($this->response());

        $this->translate(5);

        $posting = JobPosting::sole();
        $this->assertSame('Sample Bureau', $posting->company->name);
        $this->assertSame('US', $posting->company->country->code);
        $this->assertSame(ContractType::FullTime, $posting->contract_type);
        $this->assertSame(RemoteType::Other, $posting->remote_type);
        $this->assertSame('2023-07-01', $posting->published_on->format('Y-m-d'));
        $this->assertSame('89508.00', $posting->salary_min);
        $this->assertSame('116362.00', $posting->salary_max);
        $this->assertSame('USD', $posting->salary_currency);
        $this->assertSame('year', $posting->salary_interval);
        $this->assertSame('USD 89508.0-116362.0 PA', $posting->raw_salary);

        $location = $posting->locations->sole();
        $this->assertSame(['US', 'US-MO', 'Kansas City'], [$location->country_code, $location->subdivision_code, $location->city_name]);
        $this->assertSame('39.0997000', $location->latitude);
        $this->assertSame('Kansas City, Missouri', $location->raw_location);
    }

    public function test_values_that_cannot_be_converted_keep_original_text(): void
    {
        JobImport::factory()->create(['payload' => JobImportFactory::payload([
            'PositionLocation' => [
                ['LocationName' => 'Atlantis', 'CountryCode' => 'Atlantis', 'CountrySubDivisionCode' => 'Missouri', 'Latitude' => 0.0, 'Longitude' => 0.0],
                ['LocationName' => 'Bavaria, Germany', 'CountryCode' => 'Germany', 'CountrySubDivisionCode' => 'Bavaria'],
            ],
            'PositionRemuneration' => [['MinimumRange' => '100', 'MaximumRange' => '200', 'RateIntervalCode' => 'PD']],
            'PublicationStartDate' => '2023-02-30',
        ])]);
        $this->translator->shouldReceive('translate')->andReturn($this->response());

        $this->translate(5);

        $posting = JobPosting::sole();
        $this->assertNull($posting->salary_min);
        $this->assertNull($posting->salary_max);
        $this->assertNull($posting->salary_currency);
        $this->assertNull($posting->salary_interval);
        $this->assertSame('USD 100-200 PD', $posting->raw_salary);
        $this->assertNull($posting->published_on);
        $this->assertSame(
            [[null, null, null, 'Atlantis'], ['DE', null, null, 'Bavaria, Germany']],
            $posting->locations->map(fn ($l) => [$l->country_code, $l->subdivision_code, $l->latitude, $l->raw_location])->all()
        );
    }

    /**
     * @dataProvider unreadablePayloads
     */
    public function test_unreadable_payload_is_marked_without_calling_translator(string $payload): void
    {
        $jobImport = JobImport::factory()->create(['payload' => $payload]);
        $this->translator->shouldNotReceive('translate');

        $this->assertSame(1, $this->translate(10)['failed']);

        $this->assertNotNull($jobImport->fresh()->translation_failed_at);
        $this->assertSame('unreadable_payload', $jobImport->fresh()->translation_failure_reason);
        $this->assertSame(0, JobPosting::count());
    }

    public function unreadablePayloads(): array
    {
        return [
            'html' => ['<html><body>Job</body></html>'],
            'other format' => ['{"title": "Job"}'],
            'no organization' => [JobImportFactory::payload(['OrganizationName' => ''])],
        ];
    }

    /**
     * @dataProvider unusableResponses
     */
    public function test_unusable_response_is_marked_as_failed(?array $response, string $reason): void
    {
        $jobImport = JobImport::factory()->create();
        $this->translator->shouldReceive('translate')->andReturn($response);

        $this->assertSame(1, $this->translate(10)['failed']);

        $this->assertSame($reason, $jobImport->fresh()->translation_failure_reason);
        $this->assertSame(0, JobPosting::count());
    }

    public function unusableResponses(): array
    {
        return [
            'not json' => [null, 'no_result'],
            'empty' => [[], 'missing_required'],
            'no title' => [['title' => null, 'description' => '本文'], 'missing_required'],
            'no description' => [['title' => '題名', 'description' => ''], 'missing_required'],
            'unknown key' => [['title' => '題名', 'description' => '本文', 'company_name' => 'ABC'], 'unexpected_shape'],
        ];
    }

    public function test_existing_company_is_not_overwritten(): void
    {
        $country = Country::factory()->create(['code' => 'JP']);
        Company::factory()->for($country)->create(['name' => 'Sample Bureau']);
        JobImport::factory()->create();
        $this->translator->shouldReceive('translate')->andReturn($this->response());

        $this->translate(10);

        $this->assertSame('JP', Company::sole()->country->code);
        $this->assertSame(1, JobPosting::count());
    }

    public function test_service_error_stops_without_marking(): void
    {
        JobImport::factory()->count(2)->create();
        $this->translator->shouldReceive('translate')->once()->andThrow(new TranslatorUnavailableException('error'));

        try {
            $this->translate(10);
            $this->fail('例外が投げられていない');
        } catch (TranslatorUnavailableException $e) {
            $this->assertSame('error', $e->getMessage());
        }

        $this->assertSame(0, JobImport::whereNotNull('translation_failed_at')->count());
        $this->assertSame(0, JobPosting::count());
    }
}
