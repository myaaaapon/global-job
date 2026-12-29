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
     * url 属性と relate リレーションは応答を組み立てるために付けるもので、保存しない。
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

        $item->setAttribute('url', $item->fetchedJob->url);

        $relatedItems = JobPosting::whereHas('tags', function ($query) use ($item) {
            $query->whereKey($item->tags->modelKeys());
        })->where('id', '!=', $item->id)->limit(JobPosting::RELATE_DISPLAY_LIMIT)->get();

        return $item->setRelation('relate', $relatedItems);
    }
}
