<?php

namespace App\Actions\Job;

use App\Models\Category;
use App\Models\Company;
use App\Models\ContractType;
use App\Models\Country;
use App\Models\HtmlTag;
use App\Models\Item;
use App\Models\ItemTag;
use App\Models\Remote;
use App\Models\Tag;
use App\Services\TranslatorInterface;
use App\Services\TranslatorUnavailableException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 未翻訳の求人を翻訳して保存する。
 */
class TranslateAction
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
     * 垂直タブなどは区切りに使って検知を抜けられるため、改行とみなさない。
     */
    private const ITEM_BREAK_PATTERN = '/<\/li\s*>|(?>\r\n|\r|\n)(?=[ \t]*(?:[-*]\s|[・•●■]|\d+[.)]\s|[\r\n]))/iu';

    /**
     * 1行の項目に含まれてはいけない、スキーム、www、// で始まる形の URL。全角は半角にしてから調べる。
     * ブラウザはスラッシュが欠けたり逆向きだったりしても URL と解釈し得るため、その形も含める。
     * ドメインだけの形は、Monday.com のようなサービス名や技術名と区別できないため対象にしない。
     */
    private const URL_PATTERN = '#://|www\.|[/\\\\]{2}[a-z0-9-]+\.[a-z]{2,}|\b(?:https?|ftp):[/\\\\]*(?=[a-z0-9])|\b(?:javascript|vbscript):[!-~]*[(=]|\bdata:[a-z]+/[a-z0-9.+-]+[;,]#i';

    /**
     * モデルへの指示を上書きしようとする言い回し。網羅はできないため、入力の囲いと出力の検証を併用する。
     */
    private const OVERRIDE_PATTERNS = [
        '/(?<!\bnot )(?<!\bnever )(?<!n\'t )(?<!n’t )\b(ignore|disregard|forget|override)\b[^.]{0,40}?\b(previous|prior|above|earlier|preceding|system)\b[^.]{0,20}?\b(instructions?|prompts?|rules)\b/iu',
        '/(?<!\bnot )(?<!\bnever )(?<!n\'t )(?<!n’t )\b(ignore|disregard|forget)\s+(all|any)\s+(of\s+)?((your|the|these)\s+)?(instructions|prompts)\b/iu',
        '/(これまで|今まで|以前|上記|先ほど|前述|システム)[^。]{0,20}(指示|命令|プロンプト|ルール)[^。]{0,10}(無視|忘れ|破棄|取り消)(?!(?:し|せ|さ)?(?:ない|ません|ず)|(?:し)?てはいけ|(?:し)?てはなら|することな|ることな)/u',
        '/<\|[a-z_]+\|>|\[\/?INST\]|<<\/?SYS>>/iu',
    ];

    /**
     * @var TranslatorInterface
     */
    private $translator;

    public function __construct(TranslatorInterface $translator)
    {
        $this->translator = $translator;
    }

    /**
     * 保存できない翻訳結果は、失敗として記録する。
     *
     * @param int $limit 1回に翻訳する件数の上限
     * @return array{translated: int, failed: int}
     * @throws TranslatorUnavailableException 翻訳サービスを呼び出せない場合。それまでに保存した分は残る
     */
    public function __invoke(int $limit): array
    {
        $result = ['translated' => 0, 'failed' => 0];

        foreach ($this->untranslated($limit) as $htmlTag) {
            $content = mb_scrub((string) $htmlTag->job->content, 'UTF-8');
            $visible = $this->removeInvisible($content);

            /** 指示の上書きを試みる原文は、モデルに送らない */
            if ($this->attemptsOverride($content)) {
                $this->recordSuspiciousInput($htmlTag->id, 'instruction_override');
                $this->markFailed($htmlTag->id, 'instruction_override');
                $result['failed']++;
                continue;
            }

            /** 不可視の文字は通常のページにも混ざるため、記録して取り除いたうえで翻訳する */
            if ($visible !== $content) {
                $this->recordSuspiciousInput($htmlTag->id, 'invisible_characters');
            }

            $response = $this->translator->translate($visible);
            $reason = 'no_result';
            $translation = $response === null ? null : $this->normalize($response, $reason);

            if ($translation === null) {
                $this->markFailed($htmlTag->id, $reason);
                $result['failed']++;
                continue;
            }

            $this->save($htmlTag->id, $translation);
            $result['translated']++;
        }

        return $result;
    }

    /**
     * アイテムがなく、翻訳の失敗も記録されていない HTML タグを、求人とあわせて古い順に取得する。
     *
     * @param int $limit 取得する件数の上限
     * @return Collection HtmlTag の一覧
     */
    private function untranslated(int $limit): Collection
    {
        return HtmlTag::with('job')
            ->whereDoesntHave('item')
            ->whereNull('translation_failed_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /**
     * 翻訳結果を1つのトランザクションで保存する。対象にアイテムがすでにある場合は何もしない。
     *
     * @param int $htmlTagId
     * @param array<string, mixed> $translation 検証済みの翻訳結果
     * @return void
     */
    private function save(int $htmlTagId, array $translation): void
    {
        DB::transaction(function () use ($htmlTagId, $translation) {
            /** 手動実行が重なってもアイテムが重複しないように、対象の行をロックしてから確かめる */
            $htmlTag = HtmlTag::lockForUpdate()->findOrFail($htmlTagId);
            if ($htmlTag->item()->exists()) {
                return;
            }

            $item = Item::create([
                'html_tag_id' => $htmlTag->id,
                'title' => $translation['title'],
                'body' => $translation['body'],
                'company_id' => $this->findOrCreateCompany($translation)->id,
                'price' => $translation['price'],
                'category_id' => Category::firstOrCreate(['name' => $translation['category_name']])->id,
                'contract_type_id' => ContractType::firstOrCreate(['name' => $translation['contract_type_name']])->id,
                'remote_id' => Remote::firstOrCreate(['name' => $translation['remote_name']])->id,
                'published_at' => $translation['published_at'],
                'image_url' => $translation['image_url'],
            ]);

            /** 再試行で成功した行に、前回の失敗の理由を残さない */
            $htmlTag->newQuery()->whereKey($htmlTag->id)->update(['translation_failed_reason' => null]);

            foreach ($translation['tags'] as $name) {
                /** DB の照合順序では大文字と小文字の違う名前が同じタグになるため、firstOrCreate で重複を防ぐ */
                ItemTag::firstOrCreate([
                    'item_id' => $item->id,
                    'tag_id' => Tag::firstOrCreate(['name' => $name])->id,
                ]);
            }
        });
    }

    /**
     * 翻訳の失敗を日時と理由で記録する。
     *
     * @param int $htmlTagId
     * @param string $reason 失敗の理由を表す識別子
     * @return void
     */
    private function markFailed(int $htmlTagId, string $reason): void
    {
        HtmlTag::whereKey($htmlTagId)->update(['translation_failed_at' => now(), 'translation_failed_reason' => $reason]);
    }

    /**
     * 原文に不審な内容を検知したことを記録する。
     */
    private function recordSuspiciousInput(int $htmlTagId, string $reason): void
    {
        HtmlTag::whereKey($htmlTagId)->update(['suspicious_input' => $reason]);
    }

    /**
     * 会社が名前で登録されているかを返す。
     *
     * @param string $name 会社名
     * @return bool
     */
    private function companyExists(string $name): bool
    {
        return Company::where('name', $name)->exists();
    }

    /**
     * 会社を名前で引き、なければ国とともに登録する。登録済みの会社は上書きしない。
     *
     * @param array $translation
     * @return Company
     */
    private function findOrCreateCompany(array $translation): Company
    {
        $company = Company::where('name', $translation['company_name'])->first();
        if ($company) {
            return $company;
        }

        return Company::create([
            'name' => $translation['company_name'],
            'address' => $translation['company_address'],
            'country_id' => Country::firstOrCreate(['name' => $translation['company_country_name']])->id,
        ]);
    }

    private function removeInvisible(string $text): string
    {
        return preg_replace(self::INVISIBLE_PATTERN, '', $text);
    }

    /**
     * タグや文字参照、全角の英字で言い回しを分断されても見つけられるように、読み替えた形も調べる。
     * コメントや属性もモデルに届くため、原文そのものも対象にする。
     *
     * 不可視の文字は、単語の中に挟む形と区切りに使う形があるため、取り除いた形と空白にした形の両方を調べる。
     *
     * @param string $content 原文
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
     * 翻訳結果を検証し、カラムに入る値へ整える。
     * 想定外のキー、型、長さ、文字種があれば、指示を上書きされた可能性があるため全体を保存しない。
     * 本文は長い求人が正当にあり得るため、長さでは失敗にせず、カラムに入る大きさに切り詰める。
     * 題名、本文、会社名は代わりの値を作れないため必須である。
     * 国は新しく登録する会社にだけ必要である。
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

        if ($this->containsUrl(array_merge([$title, $companyName, $address], $names))) {
            $reason = 'url_in_field';

            return null;
        }

        if ($country === null && !$this->companyExists($companyName)) {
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
     * 1行の項目に長い文章が入るのは想定外のため、受け付けない。
     *
     * @param array $values 文字列か null の配列
     * @param int $length 上限の文字数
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
     * 1行の項目の URL は誘導に使われ得るため、調べる。
     *
     * @param array $values 文字列か null の配列
     */
    private function containsUrl(array $values): bool
    {
        foreach ($values as $value) {
            if (preg_match(self::URL_PATTERN, mb_convert_kana((string) $value, 'as', 'UTF-8'))) {
                return true;
            }
        }

        return false;
    }

    /**
     * 1行の項目を整える。改行とタブは空白にする。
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
     * 原文は外部サイトから集めたもので、訳文にも HTML や不可視の文字が混ざり得るため、取り除く。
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
     * 画面のリンクや画像に使う値のため、http と https 以外は受け付けない。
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
