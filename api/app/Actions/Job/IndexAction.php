<?php

namespace App\Actions\Job;

use App\Enums\JobSort;
use App\Enums\PageSize;
use App\Models\JobPosting;
use App\Models\Tag;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * 求人を検索して返す。求められたときは、絞り込みの選択肢ごとの件数も返す。
 */
class IndexAction
{
    /**
     * 検索条件は、指定されたものだけを使う。
     * 同じ条件の複数の値はいずれかに一致すればよく、条件どうしはすべてに一致する必要がある。
     * 空の配列は条件なしとする。そのまま絞り込みに渡すと何も一致しなくなる。
     *
     * @param array<string, mixed> $filters Job\IndexRequest の検証済みの値
     * @return array{jobs: LengthAwarePaginator<int, JobPosting>, facets: array{counts: array<string, array<int|string, int>>, tagNames: array<int, string>}|null} jobs は JobPosting のページ。facets は filters の facets が真でなければ null
     */
    public function __invoke(array $filters): array
    {
        $query = JobPosting::with(['company.country', 'tags', 'locations']);

        /** empty は "0" も空とみなすため、キーワードは空文字列かどうかで判定する */
        if (($filters['q'] ?? '') !== '') {
            $query->whereKeyword($filters['q']);
        }

        if (!empty($filters['categories'])) {
            $query->whereIn('category', $filters['categories']);
        }

        if (!empty($filters['company_country_codes'])) {
            $query->whereCompanyCountry($filters['company_country_codes']);
        }

        if (!empty($filters['remote_types'])) {
            $query->whereIn('remote_type', $filters['remote_types']);
        }

        if (!empty($filters['contract_types'])) {
            $query->whereIn('contract_type', $filters['contract_types']);
        }

        if (!empty($filters['tags'])) {
            $query->whereAnyTag($filters['tags']);
        }

        /** 検証を通らない値は既定の新着順にする。並び順がないまま進むとページ送りが壊れるため */
        $query->sorted(JobSort::tryFrom($filters['sort'] ?? '') ?? JobSort::New);

        return [
            'jobs' => $query->paginate((int) ($filters['limit'] ?? PageSize::Ten->value)),
            /** 件数の集計はページ送りのたびに要るものではないため、求められたときだけ数える */
            'facets' => empty($filters['facets'])
                ? null
                : $this->countFacets($filters['tags'] ?? [], $filters['company_country_codes'] ?? []),
        ];
    }

    /**
     * 件数はモデルが数える。ここでは応答に要る値をそろえるだけである。
     *
     * @param int[] $tagIds 選択中のタグ
     * @param string[] $countryCodes 選択中の国
     * @return array{counts: array<string, array<int|string, int>>, tagNames: array<int, string>} counts は条件ごとの「値 (国は code) => 件数」、tagNames は数えたタグの「ID => 名前」
     */
    private function countFacets(array $tagIds, array $countryCodes): array
    {
        $counts = JobPosting::countByFacet();

        /** 選択中の値は、どの求人にも使われていなくても選択を外せるように、件数0で選択肢に残す */
        foreach (['tags' => $tagIds, 'company_country_codes' => $countryCodes] as $key => $values) {
            foreach ($values as $value) {
                $counts[$key] += [$value => 0];
            }
        }

        return [
            'counts' => $counts,
            'tagNames' => Tag::whereKey(array_keys($counts['tags']))->pluck('name', 'id')->all(),
        ];
    }
}
