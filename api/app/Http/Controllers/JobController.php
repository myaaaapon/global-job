<?php

namespace App\Http\Controllers;

use App\Application\Contracts\JobUseCaseInterface as JobUseCase;
use App\Http\Requests\GetJobRequest;
use App\Http\Resources\JobResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class JobController extends Controller
{
    /**
     * @param JobUseCase $jobUseCase
     */
    public function __construct(private JobUseCase $jobUseCase) {}

    /**
     * 検索条件に基づいて求人情報を取得する。
     *
     * @param GetJobRequest $request リクエストオブジェクト
     * @return AnonymousResourceCollection 求人一覧のリソース
     */
    public function index(GetJobRequest $request): AnonymousResourceCollection
    {
        $jobs = $this->jobUseCase->getAllJobsBySearch(
            $request->category_id,
            $request->country_id,
            $request->remote_id,
            $request->input('tag.*.id'),
            $request->limit
        );
        return JobResource::collection($jobs);
    }

    /**
     * 指定されたIDの求人情報を取得する。
     *
     * @param  int  $id
     * @return JobResource 求人詳細のリソース
     */
    public function show(int $id): JobResource
    {
        $job = $this->jobUseCase->getJobById($id);
        return new JobResource($job);
    }
}
