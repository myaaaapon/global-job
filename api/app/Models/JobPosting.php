<?php

namespace App\Models;

use App\Enums\Category;
use App\Enums\ContractType;
use App\Enums\JobSort;
use App\Enums\RemoteType;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 表示する求人
 *
 * @property int $id
 * @property int $job_import_id
 * @property int $company_id
 * @property string $title 日本語に訳した題名
 * @property string $description 日本語に訳した仕事内容
 * @property Category $category 職種
 * @property ContractType $contract_type 契約形態
 * @property RemoteType $remote_type リモート勤務の形態
 * @property string|null $salary_min 報酬の下限
 * @property string|null $salary_max 報酬の上限
 * @property string|null $salary_currency 通貨 (ISO 4217)
 * @property string|null $salary_interval 支払い間隔
 * @property string|null $raw_salary 取得元の報酬の表記
 * @property Carbon|null $published_on 取得元が公開した日
 * @property string|null $image_url
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property-read JobImport $jobImport
 * @property-read Company $company
 * @property-read Collection|Tag[] $tags
 * @property-read Collection|JobPostingLocation[] $locations
 */
class JobPosting extends Model
{
    use HasFactory;

    public const RELATED_JOBS_DISPLAY_LIMIT = 4;

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'job_import_id',
        'company_id',
        'title',
        'description',
        'category',
        'contract_type',
        'remote_type',
        'salary_min',
        'salary_max',
        'salary_currency',
        'salary_interval',
        'raw_salary',
        'published_on',
        'image_url',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'category' => Category::class,
        'contract_type' => ContractType::class,
        'remote_type' => RemoteType::class,
        'salary_min' => 'decimal:2',
        'salary_max' => 'decimal:2',
        'published_on' => 'date',
    ];

    /**
     * @return BelongsTo
     */
    public function jobImport(): BelongsTo
    {
        return $this->belongsTo(JobImport::class);
    }

    /**
     * @return BelongsTo
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsToMany
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->withTimestamps();
    }

    /**
     * @return HasMany
     */
    public function locations(): HasMany
    {
        return $this->hasMany(JobPostingLocation::class);
    }

    /**
     * 一覧の並び順にする。
     * 報酬がない求人は、どちらの報酬順でも最後に置く。MySQL と SQLite の両方で動くように IS NULL を先に並べる。
     *
     * @param Builder<JobPosting> $query
     * @param JobSort $sort 並び順
     * @return Builder<JobPosting>
     */
    public function scopeSorted(Builder $query, JobSort $sort): Builder
    {
        match ($sort) {
            JobSort::New => $query->orderByDesc('published_on'),
            JobSort::High => $query->orderByRaw('salary_max IS NULL')->orderByDesc('salary_max'),
            JobSort::Low => $query->orderByRaw('salary_min IS NULL')->orderBy('salary_min'),
        };

        /** 同じ値の求人がページをまたいで重複や欠落をしないように、順序を一意にする */
        return $query->orderByDesc('id');
    }

    /**
     * 求人を出した会社の本社がある国で絞る。勤務地の国ではない。
     *
     * @param Builder<JobPosting> $query
     * @param string[] $codes ISO 3166-1 alpha-2。いずれかに一致すればよい
     * @return Builder<JobPosting>
     */
    public function scopeWhereCompanyCountry(Builder $query, array $codes): Builder
    {
        return $query->whereHas('company.country', function (Builder $query) use ($codes) {
            $query->whereIn('code', $codes);
        });
    }

    /**
     * 題名か仕事内容にキーワードを含む求人に絞る。
     *
     * @param Builder<JobPosting> $query
     * @param string $keyword 記号もそのままの文字として探す
     * @return Builder<JobPosting>
     */
    public function scopeWhereKeyword(Builder $query, string $keyword): Builder
    {
        /** バックスラッシュは MySQL と SQLite で文字列の書き方が違うため、エスケープには ! を使う */
        $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $keyword) . '%';

        return $query->where(function (Builder $query) use ($pattern) {
            $query->whereRaw("title LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("description LIKE ? ESCAPE '!'", [$pattern]);
        });
    }

    /**
     * 絞り込みの選択肢ごとに、すべての求人を数える。検索条件は適用しない。
     * 求人が1件もない値は含めない。テーブルと関連の知識をモデルに閉じるため、ここに置く。
     *
     * @return array<string, array<int|string, int>> 条件ごとの「値 (国は code) => 件数」
     */
    public static function countByFacet(): array
    {
        return [
            'categories' => self::countBy(self::query(), 'job_postings.category'),
            'company_country_codes' => self::countBy(
                self::query()
                    ->join('companies', 'companies.id', '=', 'job_postings.company_id')
                    ->join('countries', 'countries.id', '=', 'companies.country_id'),
                'countries.code'
            ),
            'remote_types' => self::countBy(self::query(), 'job_postings.remote_type'),
            'contract_types' => self::countBy(self::query(), 'job_postings.contract_type'),
            'tags' => self::countBy(
                self::query()->join('job_posting_tag', 'job_posting_tag.job_posting_id', '=', 'job_postings.id'),
                'job_posting_tag.tag_id'
            ),
        ];
    }

    /**
     * @param Builder<JobPosting> $query 数える求人
     * @param string $column まとめる列
     * @return array<int|string, int> 列の値 => 件数。値の順に並べる
     */
    private static function countBy(Builder $query, string $column): array
    {
        /** Enum へのキャストを避けるため、モデルにせずに取り出す */
        return $query->toBase()
            ->selectRaw("{$column} as facet_value, COUNT(*) as facet_count")
            ->groupBy($column)
            ->orderBy($column)
            ->pluck('facet_count', 'facet_value')
            ->map(fn ($count) => (int) $count)
            ->all();
    }

    /**
     * 指定したタグのいずれかが付いた求人に絞る。空の場合は何も一致しない。
     *
     * @param Builder<JobPosting> $query
     * @param int[] $tagIds タグの ID
     * @return Builder<JobPosting>
     */
    public function scopeWhereAnyTag(Builder $query, array $tagIds): Builder
    {
        return $query->whereHas('tags', function (Builder $query) use ($tagIds) {
            $query->whereKey($tagIds);
        });
    }
}
