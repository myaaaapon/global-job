<?php

namespace Database\Seeders;

use App\Models\JobSource;
use Illuminate\Database\Seeder;

class JobSourceSeeder extends Seeder
{
    /**
     * データベースのシーダーを実行します。
     *
     * @return void
     */
    public function run(): void
    {
        foreach (['TechJobs', 'JobHub', 'CareerConnect', 'GlobalHire', 'TopTalent'] as $name) {
            JobSource::factory()->create(['name' => $name, 'base_url' => 'https://www.' . strtolower($name) . '.com/']);
        }
    }
}
