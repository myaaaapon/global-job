<?php

namespace Database\Factories;

use App\Models\JobPosting;
use App\Models\JobPostingLocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobPostingLocation>
 */
class JobPostingLocationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition()
    {
        return [
            'job_posting_id' => JobPosting::factory(),
            'country_code' => 'JP',
            'subdivision_code' => 'JP-13',
            'city_name' => '渋谷区',
            'latitude' => 35.6618,
            'longitude' => 139.7041,
            'raw_location' => '東京都渋谷区',
        ];
    }
}
