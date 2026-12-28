<?php

namespace App\Http\Controllers;

use App\Application\Contracts\JobUseCaseInterface as JobUseCase;
use App\Http\Requests\GetJobRequest;
use App\Http\Resources\JobCollection;
use App\Http\Resources\JobDetailResource;

class JobController extends Controller
{
    public function __construct(private JobUseCase $jobUseCase) {}

    /**
     * 検索条件に基づいて求人情報を取得する。
     *
     * @param GetJobRequest $request リクエストオブジェクト
     * @return JobCollection 求人一覧のリソース
     */
    public function index(GetJobRequest $request): JobCollection
    {
        $jobs = $this->jobUseCase->getAllJobsBySearch(
            $request->category_id,
            $request->country_id,
            $request->remote_id,
            $request->input('tag.*.id'),
            $request->limit
        );
        return new JobCollection($jobs);
    }

    /**
     * 指定されたIDの求人情報を取得する。
     *
     * @param  int  $id
     * @return JobDetailResource 求人詳細のリソース
     */
    public function show(int $id): JobDetailResource
    {
        $job = $this->jobUseCase->getJobById($id);
        return new JobDetailResource($job);
    }
}
