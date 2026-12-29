<?php

namespace Database\Seeders;

use App\Models\FetchedJob;
use App\Models\JobSource;
use Database\Factories\FetchedJobFactory;
use Illuminate\Database\Seeder;

class FetchedJobSeeder extends Seeder
{
    /**
     * データベースのシーダーを実行します。
     *
     * @return void
     */
    public function run(): void
    {
        foreach (JobSource::inRandomOrder()->take(2)->get() as $source) {
            for ($i = 1; $i <= 10; $i++) {
                FetchedJob::factory()->for($source)->create([
                    'external_id' => "job{$i}",
                    'url' => "{$source->base_url}job{$i}",
                    'payload' => FetchedJobFactory::payload(['PositionTitle' => "Software Engineer {$i}"]),
                ]);
            }
        }
    }
}
