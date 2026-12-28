<?php

namespace App\Actions\User;

use App\Models\User;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * ログイン中のユーザーを、タグを消したうえで論理削除する。
 */
class DestroyAction
{
    /**
     * @throws Exception ユーザーが見つからない場合
     */
    public function __invoke(): void
    {
        $userId = auth()->id();

        try {
            $user = User::findOrFail($userId);
        } catch (ModelNotFoundException $e) {
            throw new Exception('User not found', 404);
        }

        $user->userTags()->delete();
        $user->delete();
    }
}
