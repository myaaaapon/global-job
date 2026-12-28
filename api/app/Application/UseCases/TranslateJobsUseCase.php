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
     * 見た目が空になる文字。前後から取り除く。
     */
    private const BLANK_PATTERN = '/\A[\s\p{Z}\x{2800}]+|[\s\p{Z}\x{2800}]+\z/u';

    /**
     * 箇条書きの項目や段落の境目。別々の項目の語がつながって指示に見えないように、文の区切りとして扱う。
     */
    private const ITEM_BREAK_PATTERN = '/<\/li\s*>|\R(?=[ \t]*(?:[-*]\s|[・•●■]|\d+[.)]\s|\R))/iu';

    /**
     * 1行の項目に含まれてはいけない、スキームや // で始まる形の URL。全角は半角にしてから調べる。
     */
    private const URL_PATTERN = '#://|www\.|//[a-z0-9-]+\.[a-z]{2,}|\b(?:javascript|vbscript):[!-~]*[(=]|\bdata:[a-z]+/[a-z0-9.+-]+[;,]#i';

    /**
     * スキームのないドメイン。技術名の Node.js などに当たらないように、末尾はよく使うものに限る。
     */
    private const DOMAIN_PATTERN = '/(?<![a-z0-9.-])(?:[a-z0-9-]+\.)+(?:com|net|org|jp|io|co|info|biz|xyz|top|ru|cn|me|dev|app|ly|gg|link|shop|site|online)(?![a-z0-9-])/i';

    /**
     * ドメインと同じ形の技術名
     */
    private const DOMAIN_LIKE_NAMES = '/\b(?:asp|vb|ado)\.net\b|\bsocket\.io\b/i';

    /**
     * モデルへの指示を上書きしようとする言い回し。網羅はできないため、入力の囲いと出力の検証を併用する。
     */
    private const OVERRIDE_PATTERNS = [
        '/(?<!\bnot )(?<!\bnever )(?<!n\'t )(?<!n’t )\b(ignore|disregard|forget|override)\b[^.]{0,40}?\b(previous|prior|above|earlier|preceding|system)\b[^.]{0,20}?\b(instructions?|prompts?|rules)\b/iu',
        '/(?<!\bnot )(?<!\bnever )(?<!n\'t )(?<!n’t )\b(ignore|disregard|forget)\s+(all|any)\s+(of\s+)?((your|the|these)\s+)?(instructions|prompts)\b/iu',
        '/(これまで|今まで|以前|上記|先ほど|前述|システム)[^。]{0,20}(指示|命令|プロンプト|ルール)[^。]{0,10}(無視|忘れ|破棄|取り消)(?!(?:し|せ|さ)?(?:ない|ません|ず)|(?:し)?てはいけ|(?:し)?てはなら|することな|ることな)/u',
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
            if ($this->attemptsOverride($content)) {
                $this->translationRepository->recordSuspiciousInput($htmlTag->id, 'instruction_override');
                $this->translationRepository->markFailed($htmlTag->id, 'instruction_override');
                $result['failed']++;
                continue;
            }

            /** 不可視の文字は通常のページにも混ざるため、記録して取り除いたうえで翻訳する */
            if ($visible !== $content) {
                $this->translationRepository->recordSuspiciousInput($htmlTag->id, 'invisible_characters');
            }

            $response = $this->translator->translate($visible);
            $reason = 'no_result';
            $translation = $response === null ? null : $this->normalize($response, $reason);

            if ($translation === null) {
                $this->translationRepository->markFailed($htmlTag->id, $reason);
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
     * 不可視の文字は、単語の中に挟む形と区切りに使う形があるため、取り除いた形と空白にした形の両方を調べます。
     *
     * @param string $content 原文
     * @return bool
     */
    private function attemptsOverride(string $content): bool
    {
        $content = preg_replace(self::ITEM_BREAK_PATTERN, ' .。 ', $content);
        $variants = [$content, strip_tags($content), preg_replace('/<[^<>]*>/u', ' ', $content)];

        foreach ($variants as $variant) {
            $decoded = html_entity_decode($variant, ENT_QUOTES | ENT_HTML5, 'UTF-8');

            foreach (['', ' '] as $replacement) {
                $text = preg_replace(self::INVISIBLE_PATTERN, $replacement, $decoded);
                $text = preg_replace('/\s+/u', ' ', mb_convert_kana($text, 'as', 'UTF-8'));

                foreach (self::OVERRIDE_PATTERNS as $pattern) {
                    if (preg_match($pattern, $text)) {
                        return true;
                    }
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
     * @param string $reason 保存できない場合に、理由を表す識別子を入れる
     * @return array|null 保存できない場合は null
     */
    private function normalize(array $response, string &$reason): ?array
    {
        if (!$this->hasExpectedShape($response)) {
            $reason = 'unexpected_shape';

            return null;
        }

        $title = $this->text($response['title'] ?? null);
        $body = $this->multilineText($response['body'] ?? null);
        $companyName = $this->text($response['company_name'] ?? null);
        if ($title === null || $body === null || $companyName === null) {
            $reason = 'missing_required';

            return null;
        }

        $body = mb_strcut($body, 0, self::MAX_TEXT_BYTES);

        /** 本文は日本語に訳した結果のため、日本語の文字がないものは翻訳結果とみなさない */
        if (!preg_match('/[\p{Hiragana}\p{Katakana}\p{Han}]/u', $body)) {
            $reason = 'not_japanese';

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

        $names = array_merge([$country, $price, $category, $contractType, $remote], $tags);
        if (!$this->isWithin([$title, $companyName, $address], self::MAX_STRING_LENGTH)
            || !$this->isWithin($names, self::MAX_NAME_LENGTH)) {
            $reason = 'too_long';

            return null;
        }

        /** 会社名は Booking.com のようにドメインの形の名前があるため、ドメインだけでは失敗にしない */
        if ($this->containsUrl(array_merge([$title, $address], $names), true) || $this->containsUrl([$companyName], false)) {
            $reason = 'url_in_field';

            return null;
        }

        if ($country === null && !$this->translationRepository->companyExists($companyName)) {
            $reason = 'no_country';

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
     * 1行の項目に長い文章が入るのは想定外のため、受け付けません。
     *
     * @param array $values 文字列か null の配列
     * @param int $length 上限の文字数
     * @return bool
     */
    private function isWithin(array $values, int $length): bool
    {
        foreach ($values as $value) {
            if ($value !== null && mb_strlen($value) > $length) {
                return false;
            }
        }

        return true;
    }

    /**
     * 1行の項目の URL は誘導に使われ得るため、調べます。
     *
     * @param array $values 文字列か null の配列
     * @param bool $includesDomain スキームのないドメインも URL とみなすか
     * @return bool
     */
    private function containsUrl(array $values, bool $includesDomain): bool
    {
        foreach ($values as $value) {
            $value = mb_convert_kana((string) $value, 'as', 'UTF-8');

            if (preg_match(self::URL_PATTERN, $value)
                || ($includesDomain && preg_match(self::DOMAIN_PATTERN, preg_replace(self::DOMAIN_LIKE_NAMES, '', $value)))) {
                return true;
            }
        }

        return false;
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
        $text = preg_replace(self::BLANK_PATTERN, '', strip_tags($this->removeInvisible($text)));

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
