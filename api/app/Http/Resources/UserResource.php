<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * ログイン中のユーザー情報の応答。
 *
 * リソースの中身は User で、matchedJobs はタグが一致する求人である。列や定義済みのリレーションではなく、ShowAction が計算して付けた値である。
 *
 * @property User $resource
 */
class UserResource extends JsonResource
{
    /**
     * @param Request $request
     * @return array
     */
    public function toArray($request): array
    {
        $user = $this->resource;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'status' => [
                'id' => $user->status->value,
                'name' => $user->status->label(),
            ],
            'tags' => $user->tags->map(function ($tag) {
                return [
                    'id' => $tag->id,
                    'name' => $tag->name,
                ];
            })->all(),
            'matched_jobs' => JobResource::collection($user->getRelation('matchedJobs')),
        ];
    }
}
