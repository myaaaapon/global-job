<?php

namespace Database\Seeders;

use App\Models\Tag;
use Illuminate\Database\Seeder;

class TagSeeder extends Seeder
{
    /**
     * データベースのシーダーを実行します。
     *
     * @return void
     */
    public function run(): void
    {
        foreach (['Nuxt.js', 'js', 'Go', 'React', 'Python', 'Java', 'PHP', 'Ruby', 'C#', 'Swift'] as $name) {
            Tag::factory()->create(['name' => $name]);
        }
    }
}
