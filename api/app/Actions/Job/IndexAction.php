<?php

namespace App\Actions\Job;

use App\Models\JobPosting;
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
     * @return LengthAwarePaginator<int, JobPosting>
     */
    public function __invoke(array $filters): LengthAwarePaginator
    {
        $query = JobPosting::with(['company.country', 'tags', 'locations']);

        if (!empty($filters['category'])) {
            $query->where('category', $filters['category']);
        }

        if (!empty($filters['company_country_code'])) {
            $query->whereCompanyCountry($filters['company_country_code']);
        }

        if (!empty($filters['remote_type'])) {
            $query->where('remote_type', $filters['remote_type']);
        }

        /** 空の配列は条件なしとする。whereAnyTag に渡すと何も一致しなくなる */
        if (!empty($filters['tag'])) {
            $query->whereAnyTag(array_column($filters['tag'], 'id'));
        }

        return $query->paginate((int) ($filters['limit'] ?? JobPosting::PAGINATION_LIMIT_10));
    }
}
