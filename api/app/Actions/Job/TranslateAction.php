<?php

namespace App\Actions\Job;

use App\Enums\Category;
use App\Enums\ContractType;
use App\Enums\RemoteType;
use App\Models\Company;
use App\Models\Country;
use App\Models\JobImport;
use App\Models\JobPosting;
use App\Models\Tag;
use App\Services\TranslatorInterface;
use App\Services\TranslatorUnavailableException;
use App\Services\UsaJobsPayloadParser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 未翻訳の求人を翻訳して保存する。
 *
 * Source は取得した応答の値を保存できる形に整えたもの、Translation は検証済みの翻訳結果である。
 *
 * @phpstan-import-type Salary from UsaJobsPayloadParser
 * @phpstan-type Location array{country_code: string|null, subdivision_code: string|null, city_name: string|null, latitude: float|null, longitude: float|null, raw_location: string}
 * @phpstan-type Source array{title: string, description: string, company_name: string, company_country: array{code: string, name: string}, contract_type: ContractType, remote_type: RemoteType, published_on: string|null, salary: Salary, locations: list<Location>}
 * @phpstan-type Translation array{title: string, description: string, category_name: string|null, tags: list<string>}
 */
class TranslateAction
{
    /**
     * string 型のカラムに入る文字数
     */
    private const MAX_STRING_LENGTH = 255;

    /**
     * 訳した仕事内容の上限バイト数。想定を超える大きさは保存しない
     */
    private const MAX_DESCRIPTION_BYTES = 65535;

    /**
     * 翻訳結果の tag の上限。超える応答は、指示を上書きされた可能性があるため全体を保存しない
     */
    private const MAX_TAGS_IN_RESPONSE = 30;

    /**
     * 1つの求人に付けるタグの上限
     */
    private const MAX_TAGS = 5;

    /**
     * 翻訳結果に含まれてよいキー
     */
    private const RESPONSE_KEYS = ['title', 'description', 'category_name', 'tag'];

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

    /**
     * @var UsaJobsPayloadParser
     */
    private $parser;

    public function __construct(TranslatorInterface $translator, UsaJobsPayloadParser $parser)
    {
        $this->translator = $translator;
        $this->parser = $parser;
    }

    /**
     * 会社名、勤務地、報酬などの答えが決まる値は、応答から取り出す。
     * 翻訳サービスには題名と仕事内容だけを渡し、翻訳、職種の判定、タグ付けを任せる。
     * 読み取れない応答と、保存できない翻訳結果は、失敗として記録する。
     *
     * @param int $limit 1回に翻訳する件数の上限
     * @return array{translated: int, failed: int, rejected_categories: int, rejected_tags: int}
     * @throws TranslatorUnavailableException 翻訳サービスを呼び出せない場合。それまでに保存した分は残る
     */
    public function __invoke(int $limit): array
    {
        $result = ['translated' => 0, 'failed' => 0, 'rejected_categories' => 0, 'rejected_tags' => 0];
        /** 表記の揺れでタグが増えないように、登録済みのタグだけを使う */
        $tags = Tag::orderBy('id')->pluck('name', 'id')->all();

        foreach ($this->untranslated($limit) as $jobImport) {
            $source = $this->read($jobImport->payload);
            if ($source === null) {
                $this->markFailed($jobImport->id, 'unreadable_payload');
                $result['failed']++;
                continue;
            }

            /** 取り出した値が保存できない場合は、料金のかかる翻訳を呼ばない */
            $reason = $this->rejectionReason($source);
            if ($reason !== null) {
                $this->markFailed($jobImport->id, $reason);
                $result['failed']++;
                continue;
            }

            $content = "{$source['title']}\n\n{$source['description']}";
            $visible = $this->removeInvisible($content);

            /** 指示の上書きを試みる原文は、モデルに送らない */
            if ($this->attemptsOverride($content)) {
                $this->recordSuspiciousInput($jobImport->id, 'instruction_override');
                $this->markFailed($jobImport->id, 'instruction_override');
                $result['failed']++;
                continue;
            }

            /** 不可視の文字は通常のページにも混ざるため、記録して取り除いたうえで翻訳する */
            if ($visible !== $content) {
                $this->recordSuspiciousInput($jobImport->id, 'invisible_characters');
            }

            $response = $this->translator->translate($visible, array_values($tags));
            $reason = 'no_result';
            $translation = $response === null ? null : $this->normalize($response, $reason);

            if ($translation === null) {
                $this->markFailed($jobImport->id, $reason);
                $result['failed']++;
                continue;
            }

            $category = $this->category($translation['category_name']);
            if ($category === null && $translation['category_name'] !== null) {
                $result['rejected_categories']++;
            }

            $tagIds = $this->tagIds($translation['tags'], $tags);
            $result['rejected_tags'] += count($translation['tags']) - count($tagIds);

            $this->save($jobImport->id, $source, $translation, $category ?? Category::Other, $tagIds);
            $result['translated']++;
        }

        return $result;
    }

    /**
     * 求人がなく、翻訳の失敗も記録されていない取得結果を、古い順に取得する。
     *
     * @param int $limit 取得する件数の上限
     * @return Collection<int, JobImport>
     */
    private function untranslated(int $limit): Collection
    {
        return JobImport::whereDoesntHave('jobPosting')
            ->whereNull('translation_failed_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /**
     * 応答から値を取り出し、翻訳しない値はカラムに入る形へ整える。
     *
     * @param string $payload 取得した生の応答
     * @return Source|null 会社名などの必須の値を読み取れない場合は null
     */
    private function read(string $payload): ?array
    {
        $source = $this->parser->parse(mb_scrub($payload, 'UTF-8'));
        if ($source === null) {
            return null;
        }

        $source['company_name'] = $this->text($source['company_name']);
        if ($source['company_name'] === null) {
            return null;
        }

        $source['published_on'] = $this->date($source['published_on']);
        $source['salary']['raw_salary'] = $this->text($source['salary']['raw_salary']);

        $locations = [];
        foreach ($source['locations'] as $location) {
            $location['city_name'] = $this->text($location['city_name']);
            $location['raw_location'] = $this->text($location['raw_location']);
            if ($location['raw_location'] !== null) {
                $locations[] = $location;
            }
        }
        $source['locations'] = $locations;

        return $source;
    }

    /**
     * 応答の値もそのまま画面に出るため、翻訳結果の1行の項目と同じ基準で調べる。
     * 切り詰めると別の会社や勤務地と同じ値になり得るため、長い値は保存しない。
     *
     * @param Source $source タグと不可視の文字を取り除いた、応答の値
     * @return string|null 保存できない理由を表す識別子。保存できる場合は null
     */
    private function rejectionReason(array $source): ?string
    {
        $values = array_merge(
            [$source['company_name'], $source['salary']['raw_salary']],
            array_column($source['locations'], 'city_name'),
            array_column($source['locations'], 'raw_location')
        );

        foreach ($values as $value) {
            if ($value !== null && mb_strlen($value) > self::MAX_STRING_LENGTH) {
                return 'too_long';
            }
        }

        return $this->containsUrl($values) ? 'url_in_field' : null;
    }

    private function category(?string $name): ?Category
    {
        return $name === null ? null : Category::fromLabel($name);
    }

    /**
     * 大文字と小文字の違いだけの名前は、登録済みのタグとみなす。
     *
     * @param string[] $names 翻訳結果のタグの名前
     * @param array<int, string> $tags 登録済みのタグの ID と名前
     * @return int[] 上限の件数までの、登録済みのタグの ID
     */
    private function tagIds(array $names, array $tags): array
    {
        $ids = array_change_key_case(array_flip($tags));
        $found = [];
        foreach ($names as $name) {
            $id = $ids[strtolower($name)] ?? null;
            if ($id !== null) {
                $found[$id] = $id;
            }
        }

        return array_slice(array_values($found), 0, self::MAX_TAGS);
    }

    /**
     * 翻訳結果を1つのトランザクションで保存する。対象の求人がすでにある場合は何もしない。
     *
     * @param int $jobImportId
     * @param Source $source 応答から取り出した値
     * @param Translation $translation 検証済みの翻訳結果
     * @param Category $category
     * @param int[] $tagIds
     * @return void
     */
    private function save(int $jobImportId, array $source, array $translation, Category $category, array $tagIds): void
    {
        DB::transaction(function () use ($jobImportId, $source, $translation, $category, $tagIds) {
            /** 手動実行が重なっても一意制約の違反で中断しないように、対象の行をロックしてから確かめる */
            $jobImport = JobImport::lockForUpdate()->findOrFail($jobImportId);
            if ($jobImport->jobPosting()->exists()) {
                return;
            }

            $posting = JobPosting::create(array_merge($source['salary'], [
                'job_import_id' => $jobImport->id,
                'company_id' => $this->findOrCreateCompany($source)->id,
                'title' => $translation['title'],
                'description' => $translation['description'],
                'category' => $category,
                'contract_type' => $source['contract_type'],
                'remote_type' => $source['remote_type'],
                'published_on' => $source['published_on'],
            ]));

            $posting->locations()->createMany($source['locations']);
            $posting->tags()->attach($tagIds);

            /** 再試行で成功した行に、前回の失敗の理由を残さない */
            JobImport::whereKey($jobImport->id)->update(['translation_failure_reason' => null]);
        });
    }

    /**
     * 翻訳の失敗を日時と理由で記録する。
     *
     * @param int $jobImportId
     * @param string $reason 失敗の理由を表す識別子
     * @return void
     */
    private function markFailed(int $jobImportId, string $reason): void
    {
        JobImport::whereKey($jobImportId)->update(['translation_failed_at' => now(), 'translation_failure_reason' => $reason]);
    }

    /**
     * 原文に不審な内容を検知したことを記録する。
     */
    private function recordSuspiciousInput(int $jobImportId, string $reason): void
    {
        JobImport::whereKey($jobImportId)->update(['suspicious_input_reason' => $reason]);
    }

    /**
     * 会社を名前で引き、なければ国とともに登録する。登録済みの会社は上書きしない。
     *
     * @param Source $source 応答から取り出した値
     * @return Company
     */
    private function findOrCreateCompany(array $source): Company
    {
        $company = Company::where('name', $source['company_name'])->first();
        if ($company) {
            return $company;
        }

        $country = $source['company_country'];

        return Company::create([
            'name' => $source['company_name'],
            'country_id' => Country::firstOrCreate(['code' => $country['code']], ['name' => $country['name']])->id,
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
     * 仕事内容は長い求人が正当にあり得るため、長さでは失敗にせず、上限の大きさに切り詰める。
     * 題名と仕事内容は代わりの値を作れないため必須である。
     * 職種とタグは決まった値と突き合わせて使うため、ここでは形だけを確かめる。
     *
     * @param array<mixed> $response
     * @param string $reason 保存できない場合に、理由を表す識別子を入れる
     * @return Translation|null 保存できない場合は null
     */
    private function normalize(array $response, string &$reason): ?array
    {
        if (!$this->hasExpectedShape($response)) {
            $reason = 'unexpected_shape';

            return null;
        }

        $title = $this->text($response['title'] ?? null);
        $description = $this->multilineText($response['description'] ?? null);
        if ($title === null || $description === null) {
            $reason = 'missing_required';

            return null;
        }

        $description = mb_strcut($description, 0, self::MAX_DESCRIPTION_BYTES);

        /** 日本語に訳した結果のため、日本語の文字がないものは翻訳結果とみなさない */
        if (!preg_match('/[\p{Hiragana}\p{Katakana}\p{Han}]/u', $description)) {
            $reason = 'not_japanese';

            return null;
        }

        if (mb_strlen($title) > self::MAX_STRING_LENGTH) {
            $reason = 'too_long';

            return null;
        }

        if ($this->containsUrl([$title])) {
            $reason = 'url_in_field';

            return null;
        }

        $tags = array_map(function ($tag) {
            return $this->text($tag);
        }, $response['tag'] ?? []);

        return [
            'title' => $title,
            'description' => $description,
            'category_name' => $this->text($response['category_name'] ?? null),
            'tags' => array_values(array_unique(array_filter($tags, fn (?string $tag) => $tag !== null))),
        ];
    }

    /**
     * @param array<mixed> $response
     * @return bool キーが想定内で、値が文字列、数値、null（tag はその配列）の場合は true
     */
    private function hasExpectedShape(array $response): bool
    {
        if (array_diff(array_keys($response), self::RESPONSE_KEYS) !== []) {
            return false;
        }

        $tags = $response['tag'] ?? [];
        if (!is_array($tags) || count($tags) > self::MAX_TAGS_IN_RESPONSE) {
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
     * 1行の項目の URL は誘導に使われ得るため、調べる。
     *
     * @param array<int, string|null> $values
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
}
