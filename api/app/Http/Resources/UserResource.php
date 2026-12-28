<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * ログイン中のユーザー情報の応答。
 *
 * リソースの中身はリポジトリが整形した配列である。
 */
class UserResource extends JsonResource
{
    /**
     * 応答を data で包まない。
     *
     * @var string|null
     */
    public static $wrap = null;

    /**
     * @param Request $request
     * @return array
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->resource['id'],
            'name' => $this->resource['name'],
            'email' => $this->resource['email'],
            'status' => $this->resource['status'],
            'tag' => $this->resource['tag'],
            'match' => JobResource::collection($this->resource['match']),
        ];
    }
}
