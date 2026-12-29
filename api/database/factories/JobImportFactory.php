<?php

namespace Database\Factories;

use App\Enums\Language;
use App\Models\JobSource;
use App\Models\JobImport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobImport>
 */
class JobImportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition()
    {
        return [
            'job_source_id' => JobSource::factory(),
            'external_id' => $this->faker->unique()->uuid(),
            'url' => $this->faker->url(),
            'payload' => self::payload(),
            'language' => Language::English,
        ];
    }

    /**
     * USAJOBS Search API の応答の1件分の形をした、架空の求人。
     *
     * @param array<string, mixed> $descriptor MatchedObjectDescriptor の上書きする項目
     * @return string
     */
    public static function payload(array $descriptor = []): string
    {
        return json_encode(['MatchedObjectDescriptor' => array_merge([
            'PositionTitle' => 'Software Engineer',
            'OrganizationName' => 'Sample Bureau',
            'PositionLocation' => [[
                'LocationName' => 'Kansas City, Missouri',
                'CountryCode' => 'United States',
                'CountrySubDivisionCode' => 'Missouri',
                'CityName' => 'Kansas City',
                'Latitude' => 39.0997,
                'Longitude' => -94.5786,
            ]],
            'PositionRemuneration' => [['MinimumRange' => '89508.0', 'MaximumRange' => '116362.0', 'RateIntervalCode' => 'PA']],
            'PositionOfferingType' => [['Name' => 'Permanent']],
            'PublicationStartDate' => '2023-07-01T00:00:00',
            'UserArea' => ['Details' => ['JobSummary' => 'Develop and maintain web applications.']],
        ], $descriptor)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
