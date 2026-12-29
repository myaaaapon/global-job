<?php

namespace App\Http\Resources;

use App\Models\JobPosting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * 求人1件分の応答。返す形と、非会員に返さない項目はここで決める。
 *
 * リソースの中身は JobPosting である。url 属性と relatedJobs（関連求人）は詳細にだけ付く。どちらも列や定義済みのリレーションではなく、ShowAction が計算して付けた値である。
 *
 * @property JobPosting $resource
 */
class JobResource extends JsonResource
{
    /**
     * @param Request $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        $item = $this->resource;

        $country = $item->company->country;

        return [
            'id' => $item->id,
            'title' => $item->title,
            'description' => $item->description,
            'published_on' => optional($item->published_on)->toIso8601String(),
            'image_url' => $item->image_url,
            'salary' => $this->when($this->isMember($request), fn () => [
                'min' => $item->salary_min,
                'max' => $item->salary_max,
                'currency' => $item->salary_currency,
                'interval' => $item->salary_interval,
                'raw' => $item->raw_salary,
            ]),
            'company' => [
                'id' => $item->company->id,
                'name' => $item->company->name,
                'country' => $country === null ? null : [
                    'code' => $country->code,
                    'name' => $country->name,
                ],
            ],
            'locations' => $item->locations->map(function ($location) {
                return [
                    'country_code' => $location->country_code,
                    'subdivision_code' => $location->subdivision_code,
                    'city_name' => $location->city_name,
                    'latitude' => $location->latitude,
                    'longitude' => $location->longitude,
                    'raw_location' => $location->raw_location,
                ];
            })->all(),
            'category' => [
                'id' => $item->category->value,
                'name' => $item->category->label(),
            ],
            'contract_type' => [
                'id' => $item->contract_type->value,
                'name' => $item->contract_type->label(),
            ],
            'tags' => $item->tags->map(function ($tag) {
                return [
                    'id' => $tag->id,
                    'name' => $tag->name,
                ];
            })->all(),
            'remote_type' => [
                'id' => $item->remote_type->value,
                'name' => $item->remote_type->label(),
            ],
            'url' => $this->when(
                $item->getAttribute('url') !== null && $this->isMember($request),
                fn () => $item->getAttribute('url')
            ),
            'related_jobs' => $this->when(
                $item->relationLoaded('relatedJobs'),
                fn () => self::collection($item->getRelation('relatedJobs'))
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
