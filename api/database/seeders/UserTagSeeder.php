<?php

namespace Database\Seeders;

use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserTagSeeder extends Seeder
{
    /**
     * データベースのシーダーを実行します。
     *
     * @return void
     */
    public function run(): void
    {
        $tags = Tag::all();

        foreach (User::all() as $user) {
            $user->tags()->attach($tags->random(rand(2, 3))->modelKeys());
        }
    }
}
