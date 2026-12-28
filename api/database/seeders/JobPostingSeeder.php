<?php

namespace Database\Seeders;

use App\Domain\Entities\Category;
use App\Domain\Entities\Company;
use App\Domain\Entities\ContractType;
use App\Domain\Entities\Country;
use App\Domain\Entities\HtmlTag;
use App\Domain\Entities\Item;
use App\Domain\Entities\ItemTag;
use App\Domain\Entities\Job;
use App\Domain\Entities\Language;
use App\Domain\Entities\Remote;
use App\Domain\Entities\Site;
use App\Domain\Entities\Tag;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * USAJOBS Search API の応答の形をしたファイル (data/) から、求人、原文、訳文を作る。
 * 項目とカラムの対応は docs/development.md の「シードのデータ」にある。
 *
 * jobs.content には応答の要素を JSON のまま、html_tags には原文の題名と本文を、items には訳文を入れる。
 * 訳文や区分など応答にない値は data/overlay.json を MatchedObjectId で引き、なければ原文などで代える。
 * そのため usajobs.json は、実際の応答に置き換えるだけで投入できる。
 *
 * URL、求人、原文のそれぞれを鍵にして更新するため、何回流しても行は増えない。
 */
class JobPostingSeeder extends Seeder
{
    /**
     * 読み込むファイル。usajobs_edge_cases.json は設計の弱点を出す架空のデータで、実データに置き換えない。
     */
    public const FILES = ['usajobs.json', 'usajobs_edge_cases.json'];

    /**
     * NOT NULL のカラムに入れる、原文に記載がない場合の値。翻訳バッチと揃える。
     */
    private const NOT_STATED = '記載なし';

    private const OTHER = 'その他';

    private const SITE = ['name' => 'Public Service Openings', 'home_url' => 'https://public-openings.example/'];

    /**
     * USAJOBS は米国政府の求人のため、雇用主の国は固定する。勤務地の国とは異なる場合がある。
     */
    private const EMPLOYER_COUNTRY = 'アメリカ合衆国';

    private const RATE_INTERVALS = ['PA' => '年', 'PH' => '時', 'PD' => '日'];

    private const CONTRACT_TYPES = ['Permanent' => '正社員', 'Term' => '契約社員', 'Temporary' => '契約社員', 'Internships' => 'インターン'];

    /**
     * 本文にする UserArea.Details の項目と、その見出し
     */
    private const SECTIONS = [
        'JobSummary' => 'Summary',
        'MajorDuties' => 'Duties',
        'Requirements' => 'Requirements',
        'Education' => 'Education',
        'Evaluations' => 'How you will be evaluated',
        'Benefits' => 'Benefits',
        'HowToApply' => 'How to apply',
        'OtherInformation' => 'Other information',
    ];

    /**
     * データベースのシーダーを実行します。
     *
     * @return void
     */
    public function run(): void
    {
        $postings = self::postings();

        DB::transaction(function () use ($postings) {
            foreach ($postings as $posting) {
                $this->save($posting);
            }
        });

        $this->report($postings);
    }

    /**
     * ファイルの求人を、overlay.json の値を重ねて返します。
     *
     * @return array<int, array{item: array, overlay: array}>
     */
    public static function postings(): array
    {
        $overlay = self::load('overlay.json');
        $postings = [];

        foreach (self::FILES as $file) {
            foreach (self::load($file)['SearchResult']['SearchResultItems'] as $item) {
                $postings[] = ['item' => $item, 'overlay' => $overlay[$item['MatchedObjectId']] ?? []];
            }
        }

        return $postings;
    }

    /**
     * @param string $file data/ の中のファイル名
     * @return array
     */
    private static function load(string $file): array
    {
        return json_decode(file_get_contents(__DIR__ . "/data/{$file}"), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param array{item: array, overlay: array} $posting
     * @return void
     */
    private function save(array $posting): void
    {
        $overlay = $posting['overlay'];
        $descriptor = $posting['item']['MatchedObjectDescriptor'];
        $title = $descriptor['PositionTitle'];
        $body = $this->body($descriptor);

        $site = Site::updateOrCreate(['name' => self::SITE['name']], self::SITE);
        $job = Job::updateOrCreate(['url' => $descriptor['PositionURI']], [
            'site_id' => $site->id,
            'content' => json_encode($posting['item'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ]);
        $htmlTag = HtmlTag::updateOrCreate(['job_id' => $job->id], [
            'title' => $title,
            'body' => $body,
            'language_id' => Language::firstOrCreate(['name' => '英語'])->id,
        ]);

        /** 翻訳バッチの対象になるように、アイテムを作らない求人を残す */
        if (($overlay['translate'] ?? true) === false) {
            return;
        }

        $company = Company::updateOrCreate(['name' => $descriptor['OrganizationName']], [
            'address' => $overlay['address'] ?? self::NOT_STATED,
            'country_id' => Country::firstOrCreate(['name' => self::EMPLOYER_COUNTRY])->id,
        ]);
        $offering = $descriptor['PositionOfferingType'][0]['Name'] ?? '';
        $published = $descriptor['PublicationStartDate'] ?? null;

        $item = Item::updateOrCreate(['html_tag_id' => $htmlTag->id], [
            'title' => $overlay['title'] ?? $title,
            'body' => $overlay['body'] ?? $body,
            'company_id' => $company->id,
            'price' => $this->price($descriptor['PositionRemuneration'] ?? []),
            'category_id' => Category::firstOrCreate(['name' => $overlay['category'] ?? self::OTHER])->id,
            'contract_type_id' => ContractType::firstOrCreate(['name' => self::CONTRACT_TYPES[$offering] ?? self::OTHER])->id,
            'remote_id' => Remote::firstOrCreate(['name' => $overlay['remote'] ?? self::OTHER])->id,
            'published_at' => $published === null ? null : substr($published, 0, 10),
        ]);

        foreach ($overlay['tags'] ?? [] as $name) {
            ItemTag::firstOrCreate(['item_id' => $item->id, 'tag_id' => Tag::firstOrCreate(['name' => $name])->id]);
        }
    }

    /**
     * 節に分かれた本文を、1つのカラムに入れる形にまとめます。
     *
     * @param array $descriptor MatchedObjectDescriptor
     * @return string
     */
    private function body(array $descriptor): string
    {
        $sections = [];
        foreach (self::SECTIONS as $key => $heading) {
            $value = $descriptor['UserArea']['Details'][$key] ?? null;
            $text = is_array($value) ? implode("\n", $value) : (string) $value;
            if ($text !== '') {
                $sections[] = "{$heading}\n{$text}";
            }
        }

        if (!empty($descriptor['QualificationSummary'])) {
            $sections[] = "Qualifications\n{$descriptor['QualificationSummary']}";
        }

        return implode("\n\n", $sections);
    }

    /**
     * 下限、上限、単位を持つ報酬を、文字列の price に収まる形にします。通貨は応答にないため USD とします。
     *
     * @param array $remunerations PositionRemuneration
     * @return string
     */
    private function price(array $remunerations): string
    {
        $ranges = array_map(function (array $range) {
            $unit = self::RATE_INTERVALS[$range['RateIntervalCode']] ?? $range['RateIntervalCode'];

            return sprintf('USD %s〜%s/%s', $this->amount($range['MinimumRange']), $this->amount($range['MaximumRange']), $unit);
        }, $remunerations);

        return $ranges === [] ? self::NOT_STATED : implode('、', $ranges);
    }

    /**
     * @param string $value 応答の金額
     * @return string
     */
    private function amount(string $value): string
    {
        $number = (float) $value;

        return number_format($number, floor($number) === $number ? 0 : 2);
    }

    /**
     * 投入した件数と、意図した弱点ごとの件数を表示します。
     *
     * @param array<int, array{item: array, overlay: array}> $postings
     * @return void
     */
    private function report(array $postings): void
    {
        if ($this->command === null) {
            return;
        }

        $intents = [];
        foreach ($postings as $posting) {
            $intents = array_merge($intents, $posting['overlay']['intents'] ?? []);
        }
        $counts = array_count_values($intents);
        ksort($counts);

        $this->command->info(sprintf('求人 %d 件を投入した。意図した弱点ごとの件数（重複あり）は次のとおり。', count($postings)));
        foreach ($counts as $intent => $count) {
            $this->command->line(sprintf('  %-24s %d', $intent, $count));
        }
    }
}
