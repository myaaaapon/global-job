<?php

namespace App\Application\UseCases;

use App\Application\Contracts\TranslateJobsUseCaseInterface;
use App\Domain\Repositories\TranslationRepositoryInterface;
use App\Domain\Services\TranslatorInterface;

class TranslateJobsUseCase implements TranslateJobsUseCaseInterface
{
    /**
     * string 型のカラムに入る文字数
     */
    private const MAX_STRING_LENGTH = 255;

    /**
     * MySQL の text 型のカラムに入るバイト数
     */
    private const MAX_TEXT_BYTES = 65535;

    /**
     * NOT NULL のカラムに入れる、原文に記載がない場合の値
     */
    private const NOT_STATED = '記載なし';

    private const OTHER = 'その他';

    /**
     * @var TranslationRepositoryInterface
     */
    private $translationRepository;

    /**
     * @var TranslatorInterface
     */
    private $translator;

    /**
     * @param TranslationRepositoryInterface $translationRepository
     * @param TranslatorInterface $translator
     */
    public function __construct(TranslationRepositoryInterface $translationRepository, TranslatorInterface $translator)
    {
        $this->translationRepository = $translationRepository;
        $this->translator = $translator;
    }

    /**
     * 未翻訳の求人を翻訳して保存します。保存できない翻訳結果は、失敗として記録します。
     *
     * @param int $limit 1回に翻訳する件数の上限
     * @return array{translated: int, failed: int}
     * @throws \App\Domain\Services\TranslatorUnavailableException 翻訳サービスを呼び出せない場合
     */
    public function translate(int $limit): array
    {
        $result = ['translated' => 0, 'failed' => 0];

        foreach ($this->translationRepository->getUntranslated($limit) as $htmlTag) {
            $response = $this->translator->translate($htmlTag->job->content);
            $translation = $response === null ? null : $this->normalize($response);

            if ($translation === null) {
                $this->translationRepository->markFailed($htmlTag->id);
                $result['failed']++;
                continue;
            }

            $this->translationRepository->save($htmlTag->id, $translation);
            $result['translated']++;
        }

        return $result;
    }

    /**
     * 翻訳結果をカラムに入る値へ整えます。
     * 題名、本文、会社名は代わりの値を作れないため必須です。
     * 国は新しく登録する会社にだけ必要です。
     *
     * @param array $response
     * @return array|null 保存できない場合は null
     */
    private function normalize(array $response): ?array
    {
        $title = $this->text($response['title'] ?? null);
        $body = $this->text($response['body'] ?? null, null);
        if ($body !== null) {
            $body = mb_strcut($body, 0, self::MAX_TEXT_BYTES);
        }
        $companyName = $this->text($response['company_name'] ?? null);
        if ($title === null || $body === null || $companyName === null) {
            return null;
        }

        $country = $this->text($response['company_country_name'] ?? null);
        if ($country === null && !$this->translationRepository->companyExists($companyName)) {
            return null;
        }

        $tags = is_array($response['tag'] ?? null) ? $response['tag'] : [];

        return [
            'title' => $title,
            'body' => $body,
            'company_name' => $companyName,
            'company_country_name' => $country,
            'company_address' => $this->text($response['company_address'] ?? null) ?? self::NOT_STATED,
            'price' => $this->text($response['price'] ?? null) ?? self::NOT_STATED,
            'category_name' => $this->text($response['category_name'] ?? null) ?? self::OTHER,
            'contract_type_name' => $this->text($response['contract_type_name'] ?? null) ?? self::OTHER,
            'remote_name' => $this->text($response['remote_name'] ?? null) ?? self::OTHER,
            'published_at' => $this->date($response['published_at'] ?? null),
            'image_url' => $this->url($response['image_url'] ?? null),
            'tags' => array_values(array_unique(array_filter(array_map(function ($tag) {
                return $this->text($tag);
            }, $tags), function (?string $tag) {
                return $tag !== null;
            }))),
        ];
    }

    /**
     * 原文は外部サイトから集めたもので、訳文にも HTML が混ざり得るため、タグを取り除きます。
     *
     * @param mixed $value
     * @param int|null $length 切り詰める文字数。null なら切り詰めない
     * @return string|null 文字列や数値でない場合と、空の場合は null
     */
    private function text($value, ?int $length = self::MAX_STRING_LENGTH): ?string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return null;
        }

        $text = trim(strip_tags((string) $value));
        if ($length !== null) {
            $text = mb_substr($text, 0, $length);
        }

        return $text === '' ? null : $text;
    }

    /**
     * @param mixed $value
     * @return string|null YYYY-MM-DD の実在する日付でない場合は null
     */
    private function date($value): ?string
    {
        if (!is_string($value) || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $matches)) {
            return null;
        }

        return checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1]) ? $value : null;
    }

    /**
     * 画面のリンクや画像に使う値のため、http と https 以外は受け付けません。
     *
     * @param mixed $value
     * @return string|null
     */
    private function url($value): ?string
    {
        if (!is_string($value) || strlen($value) > self::MAX_STRING_LENGTH) {
            return null;
        }

        return preg_match('#\Ahttps?://[^\s"\'<>]+\z#i', $value) ? $value : null;
    }
}
