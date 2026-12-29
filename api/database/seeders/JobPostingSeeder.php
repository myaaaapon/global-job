<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\FetchedJob;
use App\Models\JobPosting;
use App\Models\JobPostingLocation;
use App\Models\Tag;
use Illuminate\Database\Seeder;

class JobPostingSeeder extends Seeder
{
    /**
     * データベースのシーダーを実行します。
     *
     * @return void
     */
    public function run(): void
    {
        $companies = Company::all();
        $tags = Tag::all();
        $salaries = [
            [300000, 'month', '30万円/月'],
            [500000, 'month', '50万円/月'],
            [800000, 'month', '80万円/月'],
            [7500000, 'year', '7,500,000円/年'],
            [8500000, 'year', '8,500,000円/年'],
        ];
        $locations = [
            ['JP', 'JP-13', '渋谷区', '東京都渋谷区'],
            ['JP', 'JP-27', '大阪市', '大阪府大阪市'],
            ['US', 'US-MO', 'Kansas City', 'Kansas City, Missouri'],
            ['US', 'US-CA', 'San Francisco', 'San Francisco, California'],
        ];

        /** 翻訳バッチの対象が残るように、一部の取得結果には求人を作らない */
        foreach (FetchedJob::inRandomOrder()->take(15)->get() as $index => $fetchedJob) {
            [$amount, $interval, $text] = $salaries[array_rand($salaries)];

            $posting = JobPosting::factory()->for($fetchedJob)->create([
                'company_id' => $companies->random()->id,
                'salary_min' => $amount,
                'salary_max' => $amount,
                'salary_currency' => 'JPY',
                'salary_interval' => $interval,
                'salary_text' => $text,
            ]);
            $posting->tags()->attach($tags->random(2)->modelKeys());

            /** 勤務地で絞り込む画面で確かめられるように、3件に1件は勤務地を2つにする */
            $count = $index % 3 === 0 ? 2 : 1;
            foreach ((array) array_rand($locations, $count) as $key) {
                [$country, $subdivision, $city, $name] = $locations[$key];
                JobPostingLocation::factory()->for($posting)->create([
                    'country_code' => $country,
                    'subdivision_code' => $subdivision,
                    'city_name' => $city,
                    'latitude' => null,
                    'longitude' => null,
                    'raw_name' => $name,
                ]);
            }
        }
    }
}
