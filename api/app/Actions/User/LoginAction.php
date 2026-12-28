<?php

namespace App\Actions\User;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * メールアドレスとパスワードでログインし、トークンを発行する。
 */
class LoginAction
{
    /**
     * 以前に発行したトークンはすべて失効させる。
     *
     * @return string|null ログインに成功した場合はトークン、失敗した場合は null
     */
    public function __invoke(string $email, string $password): ?string
    {
        if (Auth::attempt(['email' => $email, 'password' => $password])) {
            $user = User::where('email', $email)->first();
            $user->tokens()->delete();
            $token = $user->createToken("login:user{$user->id}")->plainTextToken;
            return $token;
        }

        return null;
    }
}
