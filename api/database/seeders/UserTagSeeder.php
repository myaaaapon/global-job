<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Domain\Entities\User;
use App\Domain\Entities\Tag;
use App\Domain\Entities\UserTag;

class UserTagSeeder extends Seeder
{
    /**
     * データベースのシーダーを実行します。
     *
     * @return void
     */
    public function run(): void
    {
        $tagNames = [
            'free@example.com' => ['PHP', 'Go'],
            'paid@example.com' => ['React', 'Python', 'Swift'],
            'free2@example.com' => ['Java', 'Ruby'],
        ];

        foreach ($tagNames as $email => $names) {
            $user = User::withTrashed()->where('email', $email)->firstOrFail();
            foreach (Tag::whereIn('name', $names)->get() as $tag) {
                UserTag::firstOrCreate(['user_id' => $user->id, 'tag_id' => $tag->id]);
            }
        }
    }
}
