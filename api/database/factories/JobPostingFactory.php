<?php

namespace Database\Factories;

use App\Enums\Category;
use App\Enums\ContractType;
use App\Enums\RemoteType;
use App\Models\Company;
use App\Models\JobImport;
use App\Models\JobPosting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobPosting>
 */
class JobPostingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition()
    {
        return [
            'job_import_id' => JobImport::factory(),
            'company_id' => Company::factory(),
            'title' => $this->faker->jobTitle(),
            'description' => $this->faker->paragraph(),
            'category' => $this->faker->randomElement(Category::cases()),
            'contract_type' => $this->faker->randomElement(ContractType::cases()),
            'remote_type' => $this->faker->randomElement(RemoteType::cases()),
            'published_on' => $this->faker->dateTimeThisYear(),
            'image_url' => $this->faker->imageUrl(),
        ];
    }
}
