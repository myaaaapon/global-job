<?php

namespace App\Actions\Job;

use App\Models\JobPosting;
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
     * @return LengthAwarePaginator JobPosting のページ
     * @throws ModelNotFoundException
     */
    public function __invoke(?int $category, ?string $companyCountryCode, ?int $remoteType, ?array $tagIds, ?int $limit): LengthAwarePaginator
    {
        $query = JobPosting::with(['company.country', 'tags', 'locations']);

        if ($category !== null) {
            $query->where('category', $category);
        }

        if ($companyCountryCode !== null) {
            $query->whereHas('company.country', function (Builder $query) use ($companyCountryCode) {
                $query->where('code', $companyCountryCode);
            });
        }

        if ($remoteType !== null) {
            $query->where('remote_type', $remoteType);
        }

        if ($tagIds !== null) {
            $query->whereHas('tags', function (Builder $query) use ($tagIds) {
                $query->whereKey($tagIds);
            });
        }

        $limit = $limit ?? JobPosting::PAGINATION_LIMIT_10;
        $items = $query->paginate($limit);
        if (!$items) {
            throw new ModelNotFoundException('Job not found');
        }

        return $items;
    }
}
