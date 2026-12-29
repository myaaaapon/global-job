<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\JobImport;
use App\Models\JobPosting;
use App\Models\JobPostingLocation;
use App\Models\JobSource;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * マイグレーションで付けた一意制約、索引、列の型が、DB に反映されていることを確かめる。
 * テストの DB は SQLite に限られる (TestCase) ため、定義は PRAGMA で読む。
 */
class SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_external_id_is_unique_per_source(): void
    {
        $source = JobSource::factory()->create();
        JobImport::factory()->for($source)->create(['external_id' => 'abc']);
        JobImport::factory()->create(['external_id' => 'abc']);
        JobImport::factory()->for($source)->create(['external_id' => 'ABC']);

        $this->expectException(QueryException::class);
        JobImport::factory()->for($source)->create(['external_id' => 'abc']);
    }

    public function test_job_import_has_at_most_one_posting(): void
    {
        $posting = JobPosting::factory()->create();

        $this->expectException(QueryException::class);
        JobPosting::factory()->create(['job_import_id' => $posting->job_import_id]);
    }

    public function test_country_code_is_unique(): void
    {
        Country::factory()->create(['code' => 'JP']);

        $this->expectException(QueryException::class);
        Country::factory()->create(['code' => 'JP']);
    }

    public function test_tag_name_is_unique(): void
    {
        Tag::factory()->create(['name' => 'PHP']);

        $this->expectException(QueryException::class);
        Tag::factory()->create(['name' => 'PHP']);
    }

    public function test_display_names_can_be_shared(): void
    {
        User::factory()->count(2)->create(['name' => '山田 太郎']);

        $this->assertSame(2, User::count());
    }

    public function test_posting_has_many_locations(): void
    {
        $posting = JobPosting::factory()->has(JobPostingLocation::factory()->count(12), 'locations')->create();

        $this->assertCount(12, $posting->locations);
    }

    #[DataProvider('indexedColumns')]
    public function test_columns_used_for_lookup_are_indexed(string $table, string $column): void
    {
        $this->assertContains($column, $this->leadingIndexColumns($table));
    }

    /**
     * @return array<string, array{string, string}> テーブル名と列名
     */
    public static function indexedColumns(): array
    {
        $columns = [
            'companies' => ['country_id'],
            'job_imports' => ['job_source_id', 'translation_failed_at', 'suspicious_input_reason'],
            'job_postings' => ['job_import_id', 'company_id', 'category', 'contract_type', 'remote_type', 'published_on', 'salary_currency'],
            'job_posting_locations' => ['job_posting_id', 'country_code', 'subdivision_code'],
            'job_posting_tag' => ['job_posting_id', 'tag_id'],
            'tag_user' => ['user_id', 'tag_id'],
        ];
        $cases = [];
        foreach ($columns as $table => $names) {
            foreach ($names as $name) {
                $cases["{$table}.{$name}"] = [$table, $name];
            }
        }

        return $cases;
    }

    public function test_money_and_coordinates_are_not_float(): void
    {
        $columns = ['job_postings' => ['salary_min', 'salary_max'], 'job_posting_locations' => ['latitude', 'longitude']];
        foreach ($columns as $table => $names) {
            $types = $this->columnTypes($table);
            foreach ($names as $name) {
                /** SQLite は decimal を numeric として持つ */
                $this->assertSame('numeric', $types[$name], "{$table}.{$name}");
            }
        }
    }

    /**
     * @return string[] 索引の先頭の列
     */
    private function leadingIndexColumns(string $table): array
    {
        return array_map(
            fn ($index) => DB::select("PRAGMA index_info('{$index->name}')")[0]->name,
            DB::select("PRAGMA index_list('{$table}')")
        );
    }

    /**
     * @return array<string, string> 列の名前と型
     */
    private function columnTypes(string $table): array
    {
        return array_column(DB::select("PRAGMA table_info('{$table}')"), 'type', 'name');
    }
}
