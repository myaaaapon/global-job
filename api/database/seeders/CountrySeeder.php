<?php

namespace Database\Seeders;

use App\Models\Country;
use Illuminate\Database\Seeder;

class CountrySeeder extends Seeder
{
    /**
     * データベースのシーダーを実行します。
     *
     * @return void
     */
    public function run(): void
    {
        $countries = [
            'JP' => '日本',
            'US' => 'アメリカ合衆国',
            'CA' => 'カナダ',
            'GB' => 'イギリス',
            'DE' => 'ドイツ',
            'FR' => 'フランス',
            'CN' => '中国',
            'AU' => 'オーストラリア',
            'BR' => 'ブラジル',
            'IN' => 'インド',
        ];

        foreach ($countries as $code => $name) {
            Country::factory()->create(['code' => $code, 'name' => $name]);
        }
    }
}
