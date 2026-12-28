<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * 求人1件分の応答。非会員に返さない項目はここで決める。
 *
 * リソースの中身はリポジトリが整形した配列である。
 */
class JobResource extends JsonResource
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
            'title' => $this->resource['title'],
            'body' => $this->resource['body'],
            'published_at' => $this->resource['published_at'],
            'image_url' => $this->resource['image_url'],
            'price' => $this->when($this->isMember($request), $this->resource['price']),
            'company' => $this->resource['company'],
            'category' => $this->resource['category'],
            'contract_type' => $this->resource['contract_type'],
            'tag' => $this->resource['tag'],
            'remote' => $this->resource['remote'],
        ];
    }

    /**
     * 求人の API は認証なしでも呼べ、既定のガードは Bearer トークンを見ないため、sanctum を指定する。
     * ガードは認証に失敗した結果を覚えず、無効なトークンでは呼ぶたびに検索するため、判定はリクエストに残す。
     *
     * @param Request $request
     * @return bool
     */
    protected function isMember(Request $request): bool
    {
        if (!$request->attributes->has('is_member')) {
            $request->attributes->set('is_member', $request->user('sanctum') !== null);
        }

        return $request->attributes->get('is_member');
    }
}
