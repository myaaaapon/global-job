<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * 絞り込みの選択肢ごとの件数の応答。返す形はここで決める。
 *
 * リソースの中身は IndexAction が返す facets で、counts は条件ごとの「値 => 件数」、tagNames は「タグの ID => 名前」である。
 *
 * @property array{counts: array<string, array<int|string, int>>, tagNames: array<int, string>} $resource
 */
class JobFacetsResource extends JsonResource
{
    /**
     * @param Request $request
     * @return array<string, list<array<string, int|string>>>
     */
    public function toArray($request): array
    {
        ['counts' => $counts, 'tagNames' => $tagNames] = $this->resource;

        return [
            'categories' => $this->options($counts['categories'], 'id'),
            'company_country_codes' => $this->options($counts['company_country_codes'], 'code'),
            'remote_types' => $this->options($counts['remote_types'], 'id'),
            'contract_types' => $this->options($counts['contract_types'], 'id'),
            'tags' => array_map(
                fn (array $option) => ['id' => $option['id'], 'name' => $tagNames[$option['id']], 'count' => $option['count']],
                $this->options($counts['tags'], 'id')
            ),
        ];
    }

    /**
     * @param array<int|string, int> $counts 値ごとの件数
     * @param string $key 値を入れるキー
     * @return list<array<string, int|string>>
     */
    private function options(array $counts, string $key): array
    {
        return array_map(
            fn ($value, int $count) => [$key => $value, 'count' => $count],
            array_keys($counts),
            array_values($counts)
        );
    }
}
