<?php

namespace App\Actions\User;

use App\Models\User;
use App\Models\UserStatus;
use App\Models\UserTag;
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
            'status_id' => UserStatus::FREE_USER,
            'password' => Hash::make($password),
        ]);

        foreach ($tagIds as $tagId) {
            $userTag = new UserTag([
                'user_id' => $user->id,
                'tag_id' => $tagId,
            ]);
            $userTag->save();
        }
    }
}
