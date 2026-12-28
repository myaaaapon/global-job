<?php

namespace App\Actions\User;

use App\Models\User;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;

/**
 * ログイン中のユーザーのトークンをすべて失効させる。
 */
class LogoutAction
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

        $user->tokens->each(function ($token) {
            $token->delete();
        });

        Auth::guard('web')->logout();
    }
}
