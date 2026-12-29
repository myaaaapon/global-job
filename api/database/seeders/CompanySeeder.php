<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Country;
use Illuminate\Database\Seeder;

class CompanySeeder extends Seeder
{
    /**
     * データベースのシーダーを実行します。
     *
     * @return void
     */
    public function run(): void
    {
        $names = [
            'ABC Corporation', 'XYZ Ltd', 'DEF Inc', 'GHI Group', 'JKL Technologies',
            'MNO Trading', 'PQR Services', 'STU Co', 'VWX Holdings', 'YZA Enterprises',
        ];
        $countries = Country::all();

        foreach ($names as $name) {
            Company::factory()->create(['name' => $name, 'country_id' => $countries->random()->id]);
        }
    }
}
