<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use App\Enums\UserStatus;
use Illuminate\Validation\Rule;

class UpdateRequest extends FormRequest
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
        $userId = $this->user()->id;

        return [
            'name' => ['required'],
            'email' => ['required', 'email', 'unique:users,email,' . $userId],
            'password' => ['required'],
            'status' => ['required', 'integer', Rule::in(UserStatus::values())],
            'tag' => ['array'],
            /** 知らないキーは検証済みの値から黙って落ち、tag の指定がないのと同じになるため、id だけを受け付ける */
            'tag.*' => ['array:id'],
            'tag.*.id' => ['required', 'integer', Rule::exists('tags', 'id'), 'distinct'],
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
