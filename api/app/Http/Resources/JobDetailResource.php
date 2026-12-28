<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * 求人詳細の応答。一覧の項目に、求人元 URL と関連する求人を加える。
 */
class JobDetailResource extends JobResource
{
    /**
     * @param Request $request
     * @return array
     */
    public function toArray($request): array
    {
        return array_merge(parent::toArray($request), [
            'url' => $this->when($this->isMember($request), $this->resource['url']),
            'relate' => JobResource::collection($this->resource['relate']),
        ]);
    }
}
