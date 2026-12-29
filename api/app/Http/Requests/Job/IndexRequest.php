<?php

namespace App\Http\Requests\Job;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Enums\Category;
use App\Enums\RemoteType;
use App\Models\JobPosting;

class IndexRequest extends FormRequest
{
    /**
     * ユーザーがこのリクエストを行うことを許可するかどうかを判断します。
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * リクエストに適用されるバリデーションルールを取得します。
     *
     * @return array
     */
    public function rules(): array
    {
        return [
            'category' => ['integer', Rule::in(Category::values())],
            'company_country_code' => ['string', 'exists:countries,code'],
            'remote_type' => ['integer', Rule::in(RemoteType::values())],
            'tag' => ['array'],
            'tag.*.id' => ['integer', Rule::exists('tags', 'id'), 'distinct'],
            'limit' => ['integer', 'in:' . implode(',', JobPosting::getPaginationPatterns())],
        ];
    }
}
