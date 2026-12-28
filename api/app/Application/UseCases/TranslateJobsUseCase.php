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
     * 区分、国、タグ、金額の表記として想定する文字数
     */
    private const MAX_NAME_LENGTH = 100;

    private const MAX_TAGS = 30;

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
     * 翻訳結果に含まれてよいキー
     */
    private const RESPONSE_KEYS = [
        'title', 'body', 'company_name', 'company_country_name', 'company_address', 'price',
        'category_name', 'contract_type_name', 'remote_name', 'published_at', 'image_url', 'tag',
    ];

    /**
     * 画面に現れずに文章の意味や並びを変えられる文字。
     * タブと改行を除く制御文字、書式文字（ゼロ幅、書字方向の制御、タグ文字）、空白に見えるハングルの埋め草など。
     */
    private const INVISIBLE_PATTERN = '/[^\P{Cc}\t\n\r]|[\p{Cf}\x{034F}\x{115F}\x{1160}\x{3164}\x{FFA0}]/u';

    /**
     * モデルへの指示を上書きしようとする言い回し。網羅はできないため、入力の囲いと出力の検証を併用する。
     */
    private const OVERRIDE_PATTERNS = [
        '/\b(ignore|disregard|forget|override)\b[^.]{0,40}?\b(previous|prior|above|earlier|preceding|system)\b[^.]{0,20}?\b(instructions?|prompts?|rules)\b/iu',
        '/\b(ignore|disregard|forget)\s+(all|any)\s+(of\s+)?((your|the|these)\s+)?(instructions|prompts)\b/iu',
        '/(これまで|今まで|以前|上記|先ほど|前述|システム)[^。]{0,20}(指示|命令|プロンプト|ルール)[^。]{0,10}(無視|忘れ|破棄|取り消)/u',
        '/<\|[a-z_]+\|>|\[\/?INST\]|<<\/?SYS>>/iu',
    ];

    private $translationRepository;

    private $translator;

    public function __construct(TranslationRepositoryInterface $translationRepository, TranslatorInterface $translator)
    {
        $this->translationRepository = $translationRepository;
        $this->translator = $translator;
    }

    public function translate(int $limit): array
    {
        $result = ['translated' => 0, 'failed' => 0];

        foreach ($this->translationRepository->getUntranslated($limit) as $htmlTag) {
            $content = mb_scrub((string) $htmlTag->job->content, 'UTF-8');
            $visible = $this->removeInvisible($content);

            /** 指示の上書きを試みる原文は、モデルに送らない */
            if ($this->attemptsOverride($visible)) {
                $this->translationRepository->recordSuspiciousInput($htmlTag->id, 'instruction_override');
                $this->translationRepository->markFailed($htmlTag->id);
                $result['failed']++;
                continue;
            }

            /** 不可視の文字は通常のページにも混ざるため、記録して取り除いたうえで翻訳する */
            if ($visible !== $content) {
                $this->translationRepository->recordSuspiciousInput($htmlTag->id, 'invisible_characters');
            }

            $response = $this->translator->translate($visible);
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
     * @param string $text 不可視の文字を含み得る文字列
     * @return string
     */
    private function removeInvisible(string $text): string
    {
        return preg_replace(self::INVISIBLE_PATTERN, '', $text);
    }

    /**
     * タグや文字参照、全角の英字で言い回しを分断されても見つけられるように、読み替えた形も調べます。
     * コメントや属性もモデルに届くため、原文そのものも対象にします。
     *
     * @param string $content 不可視の文字を取り除いた原文
     * @return bool
     */
    private function attemptsOverride(string $content): bool
    {
        $variants = [$content, strip_tags($content), preg_replace('/<[^<>]*>/u', ' ', $content)];

        foreach ($variants as $variant) {
            $variant = $this->removeInvisible(html_entity_decode($variant, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $variant = preg_replace('/\s+/u', ' ', mb_convert_kana($variant, 'as', 'UTF-8'));

            foreach (self::OVERRIDE_PATTERNS as $pattern) {
                if (preg_match($pattern, $variant)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * 翻訳結果を検証し、カラムに入る値へ整えます。
     * 想定外のキー、型、長さ、文字種があれば、指示を上書きされた可能性があるため全体を保存しません。
     * 本文は長い求人が正当にあり得るため、長さでは失敗にせず、カラムに入る大きさに切り詰めます。
     * 題名、本文、会社名は代わりの値を作れないため必須です。
     * 国は新しく登録する会社にだけ必要です。
     *
     * @param array $response
     * @return array|null 保存できない場合は null
     */
    private function normalize(array $response): ?array
    {
        if (!$this->hasExpectedShape($response)) {
            return null;
        }

        $title = $this->text($response['title'] ?? null);
        $body = $this->multilineText($response['body'] ?? null);
        $companyName = $this->text($response['company_name'] ?? null);
        if ($title === null || $body === null || $companyName === null) {
            return null;
        }

        $body = mb_strcut($body, 0, self::MAX_TEXT_BYTES);

        /** 本文は日本語に訳した結果のため、日本語の文字がないものは翻訳結果とみなさない */
        if (!preg_match('/[\p{Hiragana}\p{Katakana}\p{Han}]/u', $body)) {
            return null;
        }

        $country = $this->text($response['company_country_name'] ?? null);
        $address = $this->text($response['company_address'] ?? null);
        $price = $this->text($response['price'] ?? null);
        $category = $this->text($response['category_name'] ?? null);
        $contractType = $this->text($response['contract_type_name'] ?? null);
        $remote = $this->text($response['remote_name'] ?? null);
        $tags = array_values(array_unique(array_filter(array_map(function ($tag) {
            return $this->text($tag);
        }, $response['tag'] ?? []), function (?string $tag) {
            return $tag !== null;
        })));

        if (!$this->isWithin([$title, $companyName, $address], self::MAX_STRING_LENGTH)
            || !$this->isWithin(array_merge([$country, $price, $category, $contractType, $remote], $tags), self::MAX_NAME_LENGTH)) {
            return null;
        }

        if ($country === null && !$this->translationRepository->companyExists($companyName)) {
            return null;
        }

        return [
            'title' => $title,
            'body' => $body,
            'company_name' => $companyName,
            'company_country_name' => $country,
            'company_address' => $address ?? self::NOT_STATED,
            'price' => $price ?? self::NOT_STATED,
            'category_name' => $category ?? self::OTHER,
            'contract_type_name' => $contractType ?? self::OTHER,
            'remote_name' => $remote ?? self::OTHER,
            'published_at' => $this->date($response['published_at'] ?? null),
            'image_url' => $this->url($response['image_url'] ?? null),
            'tags' => $tags,
        ];
    }

    /**
     * @param array $response
     * @return bool キーが想定内で、値が文字列、数値、null（tag はその配列）の場合は true
     */
    private function hasExpectedShape(array $response): bool
    {
        if (array_diff(array_keys($response), self::RESPONSE_KEYS) !== []) {
            return false;
        }

        $tags = $response['tag'] ?? [];
        if (!is_array($tags) || count($tags) > self::MAX_TAGS) {
            return false;
        }

        unset($response['tag']);
        foreach (array_merge(array_values($response), array_values($tags)) as $value) {
            if ($value !== null && !is_string($value) && !is_int($value) && !is_float($value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * 1行の項目に長い文章や URL が入るのは想定外のため、受け付けません。
     *
     * @param array $values 文字列か null の配列
     * @param int $length 上限の文字数
     * @return bool
     */
    private function isWithin(array $values, int $length): bool
    {
        foreach ($values as $value) {
            if ($value !== null && (mb_strlen($value) > $length || preg_match('#://|www\.#i', $value))) {
                return false;
            }
        }

        return true;
    }

    /**
     * 1行の項目を整えます。改行とタブは空白にします。
     *
     * @param mixed $value
     * @return string|null 文字列や数値でない場合と、空の場合は null
     */
    private function text($value): ?string
    {
        $text = $this->multilineText($value);

        return $text === null ? null : preg_replace('/[\n\t]+/', ' ', $text);
    }

    /**
     * 原文は外部サイトから集めたもので、訳文にも HTML や不可視の文字が混ざり得るため、取り除きます。
     *
     * @param mixed $value
     * @return string|null 文字列や数値でない場合と、空の場合は null
     */
    private function multilineText($value): ?string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return null;
        }

        $text = str_replace(["\r\n", "\r", "\u{2028}", "\u{2029}"], "\n", (string) $value);
        $text = trim(strip_tags($this->removeInvisible($text)));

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
        if (!is_string($value) || strlen($value) > self::MAX_STRING_LENGTH || preg_match(self::INVISIBLE_PATTERN, $value)) {
            return null;
        }

        return preg_match('#\Ahttps?://[^\s"\'<>]+\z#i', $value) ? $value : null;
    }
}
