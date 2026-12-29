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
     * @param array<string, mixed> $credentials LoginRequest の検証済みの値
     * @return string|null ログインに成功した場合はトークン、失敗した場合は null
     */
    public function __invoke(array $credentials): ?string
    {
        if (Auth::attempt(['email' => $credentials['email'], 'password' => $credentials['password']])) {
            $user = User::where('email', $credentials['email'])->first();
            $user->tokens()->delete();
            $token = $user->createToken("login:user{$user->id}")->plainTextToken;
            return $token;
        }

        return null;
    }
}
