<?php

namespace App\Actions\User;

use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use App\Models\JobPosting;

/**
 * ログイン中のユーザーを、タグが一致する求人とともに返す。
 */
class ShowAction
{
    /**
     * match リレーションは応答を組み立てるために付けるもので、保存しない。
     *
     * @return User
     * @throws ModelNotFoundException ユーザーが見つからない場合
     * @throws Exception
     */
    public function __invoke(): User
    {
        $userId = Auth::id();
        $user = User::findOrFail($userId);
        if (!$user) {
            throw new Exception('User not found', 404);
        }

        /** ユーザーが持つタグのIDの配列を取得 */
        $userTagIds = $user->tags->modelKeys();

        /** ユーザーが持つタグIDと一致する求人を取得 */
        $items = JobPosting::whereHas('tags', function ($query) use ($userTagIds) {
            $query->whereKey($userTagIds);
        })->take(JobPosting::RELATE_DISPLAY_LIMIT)->get();

        return $user->setRelation('match', $items);
    }
}
