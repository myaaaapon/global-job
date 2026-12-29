<?php

namespace App\Http\Resources;

use App\Models\JobPosting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * 求人一覧の応答全体。ページ送りの links と meta はフレームワークが付け、件数はここで meta に足す。
 */
class JobCollection extends ResourceCollection
{
    /**
     * @var class-string<JobResource>
     */
    public $collects = JobResource::class;

    /**
     * @var array{counts: array<string, array<int|string, int>>, tagNames: array<int, string>}|null
     */
    private ?array $facets;

    /**
     * @param array{jobs: LengthAwarePaginator<int, JobPosting>, facets: array{counts: array<string, array<int|string, int>>, tagNames: array<int, string>}|null} $result IndexAction の戻り値
     */
    public function __construct(array $result)
    {
        parent::__construct($result['jobs']);

        $this->facets = $result['facets'];
    }

    /**
     * ページ送りの meta とは再帰的に結合されるため、meta を返しても上書きしない。
     *
     * @param Request $request
     * @return array<string, array<string, JobFacetsResource>>
     */
    public function with($request): array
    {
        return $this->facets === null ? [] : ['meta' => ['facets' => new JobFacetsResource($this->facets)]];
    }
}
