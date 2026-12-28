<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * ログイン中のユーザー情報の応答。
 *
 * リソースの中身は User で、match リレーションに一致する求人が入っている。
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
                'id' => $user->status->id,
                'name' => $user->status->name,
            ],
            'tag' => $user->userTags->map(function ($userTag) {
                return [
                    'id' => $userTag->tag->id,
                    'name' => $userTag->tag->name,
                ];
            })->all(),
            'match' => JobResource::collection($user->getRelation('match')),
        ];
    }
}
