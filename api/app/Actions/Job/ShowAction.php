<?php

namespace App\Actions\Job;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use App\Models\JobPosting;

/**
 * 求人1件を、求人元の URL と関連する求人とともに返す。
 */
class ShowAction
{
    /**
     * url 属性と relatedJobs は、応答を組み立てるためにここで計算して付ける値で、保存しない。
     * relatedJobs はモデルに定義したリレーションではなく、setRelation で持たせるだけである。
     *
     * @return JobPosting
     * @throws ModelNotFoundException 指定されたIDに対応する求人情報が見つからない場合
     */
    public function __invoke(int $id): JobPosting
    {
        $item = JobPosting::with(['company.country', 'tags', 'locations'])->findOrFail($id);
        if (!$item) {
            throw new ModelNotFoundException('Job not found');
        }

        $item->setAttribute('url', $item->jobImport->url);

        $relatedItems = JobPosting::whereAnyTag($item->tags->modelKeys())
            ->where('id', '!=', $item->id)
            ->limit(JobPosting::RELATED_JOBS_DISPLAY_LIMIT)
            ->get();

        return $item->setRelation('relatedJobs', $relatedItems);
    }
}
