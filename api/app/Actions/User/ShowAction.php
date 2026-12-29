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
     * matchedJobs は、応答を組み立てるためにここで計算して付ける値で、保存しない。
     * モデルに定義したリレーションではなく、setRelation で持たせるだけである。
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
        $items = JobPosting::whereAnyTag($userTagIds)->take(JobPosting::RELATED_JOBS_DISPLAY_LIMIT)->get();

        return $user->setRelation('matchedJobs', $items);
    }
}
