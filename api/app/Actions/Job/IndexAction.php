<?php

namespace App\Actions\Job;

use App\Models\JobPosting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * 求人を検索して一覧を返す。
 */
class IndexAction
{
    /**
     * 検索条件は、指定されたものだけを使う。複数のタグは、いずれかに一致すればよい。
     *
     * @param array<string, mixed> $filters Job\IndexRequest の検証済みの値
     * @return LengthAwarePaginator JobPosting のページ
     */
    public function __invoke(array $filters): LengthAwarePaginator
    {
        return JobPosting::with(['company.country', 'tags', 'locations'])
            ->when(
                $filters['category'] ?? null,
                fn (Builder $query, string $category) => $query->where('category', $category)
            )
            ->when(
                $filters['company_country_code'] ?? null,
                fn (Builder $query, string $code) => $query->whereCompanyCountry($code)
            )
            ->when(
                $filters['remote_type'] ?? null,
                fn (Builder $query, string $remoteType) => $query->where('remote_type', $remoteType)
            )
            ->when(
                $filters['tag'] ?? null,
                fn (Builder $query, array $tags) => $query->whereAnyTag(array_column($tags, 'id'))
            )
            ->paginate((int) ($filters['limit'] ?? JobPosting::PAGINATION_LIMIT_10));
    }
}
