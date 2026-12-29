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
     * 区分は入力で変更させないため、更新する項目を1つずつ指定する。
     *
     * @param array<string, mixed> $input User\UpdateRequest の検証済みの値
     */
    public function __invoke(array $input): void
    {
        $userId = Auth::id();
        $user = User::findOrFail($userId);

        $user->name = $input['name'];
        $user->email = $input['email'];
        $user->password = Hash::make($input['password']);
        $user->save();

        $user->tags()->sync(array_column($input['tags'] ?? [], 'id'));
    }
}
