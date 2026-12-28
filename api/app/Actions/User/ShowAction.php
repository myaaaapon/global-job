<?php

namespace App\Actions\User;

use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use App\Models\Item;
use App\Models\Job;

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
        $userTagIds = $user->userTags->pluck('tag_id')->toArray();

        /** ユーザーが持つタグIDと一致するItemを取得 */
        $items = Item::whereHas('itemTags', function ($query) use ($userTagIds) {
            $query->whereIn('tag_id', $userTagIds);
        })->take(Job::RELATE_DISPLAY_LIMIT)->get();

        return $user->setRelation('match', $items);
    }
}
