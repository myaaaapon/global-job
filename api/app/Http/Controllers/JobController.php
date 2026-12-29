<?php

namespace App\Http\Controllers;

use App\Actions\Job\IndexAction;
use App\Actions\Job\ShowAction;
use App\Http\Requests\Job\IndexRequest;
use App\Http\Resources\JobCollection;
use App\Http\Resources\JobResource;

class JobController extends Controller
{
    /**
     * 検索条件に基づいて求人情報を取得する。
     *
     * @param IndexRequest $request リクエストオブジェクト
     * @param IndexAction $action
     * @return JobCollection 求人一覧のリソース
     */
    public function index(IndexRequest $request, IndexAction $action): JobCollection
    {
        return new JobCollection($action($request->validated()));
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
