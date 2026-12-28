<?php

namespace App\Actions\Job;

use App\Models\Item;
use App\Models\Job;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * 求人を検索して一覧を返す。
 */
class IndexAction
{
    /**
     * 検索条件は、指定されたものだけを使う。複数のタグは、いずれかに一致すればよい。
     *
     * @param int[]|null $tagIds
     * @return LengthAwarePaginator Item のページ
     * @throws ModelNotFoundException
     */
    public function __invoke(?int $categoryId, ?int $countryId, ?int $remoteId, ?array $tagIds, ?int $limit): LengthAwarePaginator
    {
        $query = Item::with(['company.country', 'category', 'contractType', 'itemTags.tag', 'remote']);

        if ($categoryId !== null) {
            $query->where('category_id', $categoryId);
        }

        if ($countryId !== null) {
            $query->whereHas('company', function (Builder $query) use ($countryId) {
                $query->where('country_id', $countryId);
            });
        }

        if ($remoteId !== null) {
            $query->where('remote_id', $remoteId);
        }

        if ($tagIds !== null) {
            $query->whereHas('itemTags', function (Builder $query) use ($tagIds) {
                $query->whereIn('tag_id', $tagIds);
            });
        }

        $limit = $limit ?? Job::PAGINATION_LIMIT_10;
        $items = $query->paginate($limit);
        if (!$items) {
            throw new ModelNotFoundException('Job not found');
        }

        return $items;
    }
}
