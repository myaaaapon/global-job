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
     * @param int[] $tagIds
     */
    public function __invoke(string $name, string $email, string $password, array $tagIds): void
    {
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'status' => UserStatus::Free,
            'password' => Hash::make($password),
        ]);

        $user->tags()->attach($tagIds);
    }
}
