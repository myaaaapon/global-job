<?php

namespace App\Actions\Job;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use App\Models\Item;
use App\Models\Job;

/**
 * 求人1件を、求人元の URL と関連する求人とともに返す。
 */
class ShowAction
{
    /**
     * url 属性と relate リレーションは応答を組み立てるために付けるもので、保存しない。
     *
     * @return Item
     * @throws ModelNotFoundException 指定されたIDに対応する求人情報が見つからない場合
     */
    public function __invoke(int $id): Item
    {
        $item = Item::with(['company.country', 'category', 'contractType', 'itemTags.tag', 'remote'])->findOrFail($id);
        if (!$item) {
            throw new ModelNotFoundException('Job not found');
        }

        $item->setAttribute('url', $item->htmlTag->job->url);

        $relatedItems = Item::whereHas('itemTags', function ($query) use ($item) {
            $query->whereIn('tag_id', $item->itemTags->pluck('tag_id'));
        })->where('id', '!=', $item->id)->limit(Job::RELATE_DISPLAY_LIMIT)->get();

        return $item->setRelation('relate', $relatedItems);
    }
}
