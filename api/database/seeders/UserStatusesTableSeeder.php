<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Domain\Entities\UserStatus;

class UserStatusesTableSeeder extends Seeder
{
    /**
     * データベースのシーダーを実行します。
     *
     * @return void
     */
    public function run(): void
    {
        $names = [
            UserStatus::ADMIN => '管理者',
            UserStatus::FREE_USER => '無料ユーザー',
            UserStatus::PAID_USER => '有料ユーザー',
        ];

        /** ID は定数で参照するため、指定して作る */
        foreach ($names as $id => $name) {
            UserStatus::unguarded(fn () => UserStatus::firstOrCreate(['id' => $id], ['name' => $name]));
        }
    }
}
