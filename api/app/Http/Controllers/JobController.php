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
     * @return JobCollection 求人の一覧と、求められたときは絞り込みの件数
     */
    public function index(IndexRequest $request, IndexAction $action): JobCollection
    {
        return new JobCollection($action($request->validated()));
    }

    /**
     * 指定された ID の求人情報を取得する。
     *
     * @return JobResource 求人の詳細と、同じ職種の関連求人
     */
    public function show(int $id, ShowAction $action): JobResource
    {
        $job = $action($id);
        return new JobResource($job);
    }
}
