<?php

namespace App\Actions\User;

use App\Models\User;
use App\Models\UserTag;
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

        $userTagIds = UserTag::where('user_id', $userId)->pluck('tag_id')->toArray();
        $tagsToAttach = array_diff($tagIds, $userTagIds);
        $tagsToDetach = array_diff($userTagIds, $tagIds);
        foreach ($tagsToAttach as $tagId) {
            UserTag::create([
                'user_id' => $userId,
                'tag_id' => $tagId,
            ]);
        }
        UserTag::where('user_id', $userId)->whereIn('tag_id', $tagsToDetach)->delete();
    }
}
