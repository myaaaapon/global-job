<?php

namespace Database\Seeders;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;

class UsersTableSeeder extends Seeder
{
    /**
     * データベースのシーダーを実行します。
     *
     * @return void
     */
    public function run(): void
    {
        $users = [
            ['name' => '山田 太郎', 'email' => 'taro@example.com', 'status' => UserStatus::Free],
            ['name' => '佐藤 花子', 'email' => 'hanako@example.com', 'status' => UserStatus::Paid],
            ['name' => '鈴木 次郎', 'email' => 'jiro@example.com', 'status' => UserStatus::Free],
        ];

        foreach ($users as $user) {
            User::factory()->create($user);
        }
    }
}
