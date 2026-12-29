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
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'category' => ['integer', Rule::in(Category::values())],
            'company_country_code' => ['string', 'exists:countries,code'],
            'remote_type' => ['integer', Rule::in(RemoteType::values())],
            'tag' => ['array'],
            /** 知らないキーは検証済みの値から黙って落ち、tag の指定がないのと同じになるため、id だけを受け付ける */
            'tag.*' => ['array:id'],
            'tag.*.id' => ['required', 'integer', Rule::exists('tags', 'id'), 'distinct'],
            'limit' => ['integer', 'in:' . implode(',', JobPosting::getPaginationPatterns())],
        ];
    }

    /**
     * array の既定の文言では、知らないキーが理由だと分からないため差し替える。
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tag.*.array' => ':attributeには、id だけを持つ配列を指定してください。',
        ];
    }
}
