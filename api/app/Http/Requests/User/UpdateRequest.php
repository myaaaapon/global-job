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
     * @return array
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
            'tag.*.id' => ['integer', Rule::exists('tags', 'id'), 'distinct'],
        ];
    }
}
