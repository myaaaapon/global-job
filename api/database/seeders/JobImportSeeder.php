<?php

namespace Database\Seeders;

use App\Models\JobImport;
use App\Models\JobSource;
use Database\Factories\JobImportFactory;
use Illuminate\Database\Seeder;

class JobImportSeeder extends Seeder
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
                JobImport::factory()->for($source)->create([
                    'external_id' => "job{$i}",
                    'url' => "{$source->base_url}job{$i}",
                    'payload' => JobImportFactory::payload(['PositionTitle' => "Software Engineer {$i}"]),
                ]);
            }
        }
    }
}
