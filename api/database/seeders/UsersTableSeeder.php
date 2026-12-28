<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Domain\Entities\User;
use App\Domain\Entities\UserStatus;
use Illuminate\Support\Facades\Hash;

class UsersTableSeeder extends Seeder
{
    /**
     * データベースのシーダーを実行します。
     *
     * @return void
     */
    public function run(): void
    {
        /** 個人を表さない名前と、例示用に予約された example.com のアドレスを使う */
        $users = [
            'free@example.com' => ['name' => 'サンプル無料会員', 'status_id' => UserStatus::FREE_USER],
            'paid@example.com' => ['name' => 'サンプル有料会員', 'status_id' => UserStatus::PAID_USER],
            'free2@example.com' => ['name' => 'サンプル無料会員2', 'status_id' => UserStatus::FREE_USER],
        ];

        foreach ($users as $email => $attributes) {
            /** 退会済みの行も email の一意制約の対象になるため、含めて探す */
            User::withTrashed()->firstOrCreate(['email' => $email], $attributes + ['password' => Hash::make('password')]);
        }
    }
}
