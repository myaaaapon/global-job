<?php

namespace App\Actions\User;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * ユーザーを無料ユーザーとして登録する。
 */
class StoreAction
{
    /**
     * 区分は入力を使わない。入力の値を使うと、誰でも管理者として登録できる。
     *
     * @param array<string, mixed> $input User\StoreRequest の検証済みの値
     */
    public function __invoke(array $input): void
    {
        $user = User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'status' => UserStatus::Free,
            'password' => Hash::make($input['password']),
        ]);

        $user->tags()->attach(array_column($input['tags'] ?? [], 'id'));
    }
}
