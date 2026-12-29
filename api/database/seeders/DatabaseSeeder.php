<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * アプリケーションのデータベースにシードを挿入します。
     *
     * @return void
     */
    public function run(): void
    {
        $this->call(UsersTableSeeder::class);
        $this->call(TagSeeder::class);
        $this->call(UserTagSeeder::class);
        $this->call(JobSourceSeeder::class);
        $this->call(CountrySeeder::class);
        $this->call(CompanySeeder::class);
        $this->call(FetchedJobSeeder::class);
        $this->call(JobPostingSeeder::class);
    }
}
