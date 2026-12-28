<?php

namespace App\Http\Resources;

use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * 求人1件分の応答。返す形と、非会員に返さない項目はここで決める。
 *
 * リソースの中身は Item である。url 属性と relate リレーションは詳細にだけ付く。
 *
 * @property Item $resource
 */
class JobResource extends JsonResource
{
    /**
     * @param Request $request
     * @return array
     */
    public function toArray($request): array
    {
        $item = $this->resource;

        return [
            'id' => $item->id,
            'title' => $item->title,
            'body' => $item->body,
            'published_at' => $item->published_at,
            'image_url' => $item->image_url,
            'price' => $this->when($this->isMember($request), $item->price),
            'company' => [
                'id' => $item->company->id,
                'name' => $item->company->name,
                'address' => $item->company->address,
                'country' => [
                    'id' => $item->company->country->id,
                    'name' => $item->company->country->name,
                ],
            ],
            'category' => [
                'id' => $item->category->id,
                'name' => $item->category->name,
            ],
            'contract_type' => [
                'id' => $item->contractType->id,
                'name' => $item->contractType->name,
            ],
            'tag' => $item->itemTags->map(function ($itemTag) {
                return [
                    'id' => $itemTag->tag->id,
                    'name' => $itemTag->tag->name,
                ];
            })->all(),
            'remote' => [
                'id' => $item->remote->id,
                'name' => $item->remote->name,
            ],
            'url' => $this->when(
                $item->getAttribute('url') !== null && $this->isMember($request),
                fn () => $item->getAttribute('url')
            ),
            'relate' => $this->when(
                $item->relationLoaded('relate'),
                fn () => self::collection($item->getRelation('relate'))
            ),
        ];
    }

    /**
     * 求人の API は認証なしでも呼べ、既定のガードは Bearer トークンを見ないため、sanctum を指定する。
     * ガードは認証に失敗した結果を覚えず、無効なトークンでは呼ぶたびに検索するため、判定はリクエストに残す。
     *
     * @param Request $request
     * @return bool
     */
    private function isMember(Request $request): bool
    {
        if (!$request->attributes->has('is_member')) {
            $request->attributes->set('is_member', $request->user('sanctum') !== null);
        }

        return $request->attributes->get('is_member');
    }
}
