<?php

namespace App\Http\Controllers;

use App\Actions\Job\IndexAction;
use App\Actions\Job\ShowAction;
use App\Http\Requests\GetJobRequest;
use App\Http\Resources\JobResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class JobController extends Controller
{
    /**
     * 検索条件に基づいて求人情報を取得する。
     *
     * @param GetJobRequest $request リクエストオブジェクト
     * @param IndexAction $action
     * @return AnonymousResourceCollection 求人一覧のリソース
     */
    public function index(GetJobRequest $request, IndexAction $action): AnonymousResourceCollection
    {
        $jobs = $action(
            $request->category,
            $request->company_country_code,
            $request->remote_type,
            $request->input('tag.*.id'),
            $request->limit
        );
        return JobResource::collection($jobs);
    }

    /**
     * 指定されたIDの求人情報を取得する。
     *
     * @param  int  $id
     * @param  ShowAction  $action
     * @return JobResource 求人詳細のリソース
     */
    public function show(int $id, ShowAction $action): JobResource
    {
        $job = $action($id);
        return new JobResource($job);
    }
}
