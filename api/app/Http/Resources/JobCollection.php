<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Arr;

/**
 * ページネーション付きの求人一覧の応答。
 */
class JobCollection extends ResourceCollection
{
    /**
     * @var string
     */
    public $collects = JobResource::class;

    /**
     * ページネーション情報があるため、null でも一覧は data に入る。
     *
     * @var string|null
     */
    public static $wrap = null;

    /**
     * Laravel の既定の links と meta にはせず、ページネータの項目をトップレベルに置く。
     * 公開済みの応答の形を変えないためである。
     *
     * @param Request $request
     * @param array $paginated ページネータを配列にしたもの
     * @param array $default 既定の links と meta
     * @return array
     */
    public function paginationInformation(Request $request, array $paginated, array $default): array
    {
        return Arr::except($paginated, 'data');
    }
}
