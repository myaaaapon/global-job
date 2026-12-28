<?php

namespace Tests\Feature;

use App\Domain\Entities\Company;
use App\Domain\Entities\HtmlTag;
use App\Domain\Entities\Item;
use App\Domain\Entities\ItemTag;
use App\Domain\Entities\Job;
use App\Domain\Entities\User;
use App\Domain\Entities\UserStatus;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\JobPostingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * usajobs.json は実データに置き換えるため、件数はファイルから数え、特定の値は弱点を出すファイルの分だけを確かめる。
 * SQLite はカラム長を検査しないため、MySQL の上限はここで確かめる。
 */
class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    private const STRING_LIMIT = 255;

    private const TEXT_LIMIT_BYTES = 65535;

    private const TABLES = [
        'users', 'user_statuses', 'tags', 'user_tags', 'sites', 'languages', 'categories', 'contract_types',
        'remotes', 'countries', 'companies', 'jobs', 'html_tags', 'items', 'item_tags',
    ];

    public function test_seeds_one_posting_per_search_result_item(): void
    {
        $this->seed(DatabaseSeeder::class);

        $postings = JobPostingSeeder::postings();
        $untranslated = array_filter($postings, fn (array $posting) => ($posting['overlay']['translate'] ?? true) === false);

        $this->assertSame(count($postings), Job::count());
        $this->assertSame(count($postings), HtmlTag::count());
        $this->assertSame(count($postings) - count($untranslated), Item::count());
        $this->assertSame(count($untranslated), HtmlTag::whereDoesntHave('item')->count());
        $this->assertSame(UserStatus::getStatusIds(), UserStatus::orderBy('id')->pluck('id')->all());
    }

    public function test_seeding_twice_does_not_add_rows(): void
    {
        $this->seed(DatabaseSeeder::class);
        $first = $this->rowCounts();

        /** 退会した利用者がいても、一意制約に反せず流せる */
        User::where('email', 'free@example.com')->firstOrFail()->delete();
        $this->seed(DatabaseSeeder::class);

        $this->assertSame($first, $this->rowCounts());
    }

    public function test_values_fit_in_columns(): void
    {
        $this->seed(DatabaseSeeder::class);

        $strings = [
            'html_tags.title' => HtmlTag::pluck('title'),
            'items.title' => Item::pluck('title'),
            'items.price' => Item::pluck('price'),
            'companies.name' => Company::pluck('name'),
            'companies.address' => Company::pluck('address'),
            'jobs.url' => Job::pluck('url'),
        ];
        foreach ($strings as $column => $values) {
            $this->assertLessThanOrEqual(self::STRING_LIMIT, $values->map(fn ($value) => mb_strlen($value))->max(), $column);
        }

        $texts = [
            'jobs.content' => Job::pluck('content'),
            'html_tags.body' => HtmlTag::pluck('body'),
            'items.body' => Item::pluck('body'),
        ];
        foreach ($texts as $column => $values) {
            $this->assertLessThanOrEqual(self::TEXT_LIMIT_BYTES, $values->map(fn ($value) => strlen($value))->max(), $column);
        }
    }

    public function test_seeds_values_near_column_limits(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(self::STRING_LIMIT, $this->longest(HtmlTag::pluck('title')->all()));
        $this->assertSame(self::STRING_LIMIT, $this->longest(Item::pluck('title')->all()));
        $this->assertGreaterThan(230, $this->longest(Company::pluck('name')->all()));
        $this->assertGreaterThan(200, $this->longest(Company::pluck('address')->all()));
        $this->assertGreaterThan(60000, max(array_map('strlen', Job::pluck('content')->all())));
        $this->assertGreaterThan(60000, max(array_map('strlen', Item::pluck('body')->all())));
    }

    public function test_seeds_missing_values_multiple_ranges_and_special_characters(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertTrue(Item::where('price', '記載なし')->exists());
        $this->assertTrue(Company::where('address', '記載なし')->exists());
        $this->assertTrue(Item::whereNull('published_at')->exists());
        $this->assertTrue(Item::whereNotIn('id', ItemTag::select('item_id'))->exists());
        $this->assertTrue(Item::where('price', 'USD 43.08〜56/時、USD 48.12〜62.55/時')->exists());
        $this->assertTrue(Item::groupBy('company_id')->havingRaw('count(*) > 1')->select('company_id')->exists());

        $titles = HtmlTag::pluck('title')->implode("\n") . Item::pluck('title')->implode("\n");
        foreach (['🌸', 'ＳＲＥ', 'é', '<canvas>'] as $expected) {
            $this->assertStringContainsString($expected, $titles);
        }
        $this->assertTrue(HtmlTag::where('body', 'like', '%<ul>%')->exists());
    }

    public function test_data_files_contain_no_email_address(): void
    {
        foreach (JobPostingSeeder::postings() as $posting) {
            $this->assertDoesNotMatchRegularExpression('/[\w.+-]+@[\w-]+\.\w+/', json_encode($posting, JSON_UNESCAPED_UNICODE));
        }
    }

    /**
     * @param string[] $values
     * @return int 最も長い値の文字数
     */
    private function longest(array $values): int
    {
        return max(array_map('mb_strlen', $values));
    }

    /**
     * @return array<string, int>
     */
    private function rowCounts(): array
    {
        $counts = [];
        foreach (self::TABLES as $table) {
            $counts[$table] = DB::table($table)->count();
        }

        return $counts;
    }
}
