<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Response;

class LoginRequest extends FormRequest
{
    /**
     * リクエストを行うことを許可するかどうかを判断します。
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true; /** 特定の認可ロジックがないため、常に true に設定します。 */
    }

    /**
     * リクエストに適用されるバリデーションルールを取得します。
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'password' => ['required'],
        ];
    }

    /**
     * バリデーションが失敗した場合の処理を行います。
     *
     * @param  Validator  $validator
     * @return void
     *
     * @throws ValidationException
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new ValidationException($validator, response()->json($validator->errors(), Response::HTTP_UNPROCESSABLE_ENTITY));
    }
}
