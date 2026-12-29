<?php

namespace App\Http\Requests\Job;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Enums\Category;
use App\Enums\ContractType;
use App\Enums\JobSort;
use App\Enums\PageSize;
use App\Enums\RemoteType;

class IndexRequest extends FormRequest
{
    /**
     * 1つの条件に指定できる値の数。exists の検証は要素ごとに DB を1回引くため、上限を置く。
     */
    public const MAX_FILTER_VALUES = 50;

    /**
     * キーワードの文字数。画面にも同じ値があり（web の KEYWORD_MAX_LENGTH）、ずれると画面が切った値を API が拒む。
     */
    public const KEYWORD_MAX_LENGTH = 100;

    /**
     * 求人の検索は誰でも行える。会員かどうかは並び順の制限にだけ使う。
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * クエリ文字列では真偽値も文字列で届くため、検証の前に真偽値へ直す。
     * 真偽と読めない値は null にし、boolean の検証で弾く。
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('facets')) {
            $this->merge([
                'facets' => filter_var($this->input('facets'), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE),
            ]);
        }
    }

    /**
     * 指定された条件だけを検証する。未指定の条件は、絞り込みに使わない。
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['string', 'max:' . self::KEYWORD_MAX_LENGTH],
            'categories' => ['array', 'max:' . self::MAX_FILTER_VALUES],
            'categories.*' => ['integer', Rule::in(Category::values()), 'distinct'],
            'company_country_codes' => ['array', 'max:' . self::MAX_FILTER_VALUES],
            'company_country_codes.*' => ['string', 'exists:countries,code', 'distinct'],
            'remote_types' => ['array', 'max:' . self::MAX_FILTER_VALUES],
            'remote_types.*' => ['integer', Rule::in(RemoteType::values()), 'distinct'],
            'contract_types' => ['array', 'max:' . self::MAX_FILTER_VALUES],
            'contract_types.*' => ['integer', Rule::in(ContractType::values()), 'distinct'],
            'tags' => ['array', 'max:' . self::MAX_FILTER_VALUES],
            'tags.*' => ['integer', Rule::exists('tags', 'id'), 'distinct'],
            /** 報酬を返さない非会員でも、並び順から大小が分かるため、報酬順は会員に限る */
            'sort' => ['string', Rule::in($this->allowedSorts())],
            'limit' => ['integer', Rule::in(PageSize::values())],
            'facets' => ['boolean'],
        ];
    }

    /**
     * in の既定の文言では、非会員に報酬順を使えないことが伝わらないため差し替える。
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        if ($this->isMember()) {
            return [];
        }

        $allowed = implode('、', $this->allowedSorts());
        $memberOnly = implode('、', array_diff(JobSort::values(), $this->allowedSorts()));

        return [
            'sort.in' => ":attributeには {$allowed} を指定してください。報酬順 ({$memberOnly}) は会員だけが使えます。",
        ];
    }

    /**
     * @return string[] このリクエストの利用者が指定できる並び順
     */
    private function allowedSorts(): array
    {
        return $this->isMember() ? JobSort::values() : [JobSort::New->value];
    }

    /**
     * JobResource が報酬を返すかどうかと同じ判定にする。
     *
     * @return bool
     */
    private function isMember(): bool
    {
        return $this->user('sanctum') !== null;
    }
}
