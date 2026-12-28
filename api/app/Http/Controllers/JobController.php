<?php

namespace App\Http\Controllers;

use App\Application\Contracts\JobUseCaseInterface as JobUseCase;
use Illuminate\Http\JsonResponse;
use App\Http\Requests\GetJobRequest;

class JobController extends Controller
{
    public function __construct(private JobUseCase $jobUseCase) {}

    /**
     * 検索条件に基づいて求人情報を取得する。
     *
     * @param GetJobRequest $request リクエストオブジェクト
     * @return JsonResponse JSONレスポンス
     */
    public function index(GetJobRequest $request): JsonResponse
    {
        $jobs = $this->jobUseCase->getAllJobsBySearch(
            $request->category_id,
            $request->country_id,
            $request->remote_id,
            $request->input('tag.*.id'),
            $request->limit
        );
        return response()->json($jobs);
    }

    /**
     * 指定されたIDの求人情報を取得する。
     *
     * @param  int  $id
     * @return JsonResponse JSONレスポンス
     */
    public function show(int $id): JsonResponse
    {
        $job = $this->jobUseCase->getJobById($id);
        return response()->json($job);
    }
}
