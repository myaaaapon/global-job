<?php

namespace App\Actions\User;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * ログイン中のユーザーの情報とタグを置き換える。
 */
class UpdateAction
{
    /**
     * @param int[] $tagIds
     */
    public function __invoke(string $name, string $email, string $password, array $tagIds): void
    {
        $userId = Auth::id();
        $user = User::findOrFail($userId);

        $user->name = $name;
        $user->email = $email;
        $user->password = Hash::make($password);
        $user->save();

        $user->tags()->sync($tagIds);
    }
}
