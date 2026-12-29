<?php

namespace App\Models;

use App\Enums\Category;
use App\Enums\ContractType;
use App\Enums\RemoteType;
use Carbon\Carbon;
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
 * @property int $fetched_job_id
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
 * @property string|null $salary_text 取得元の報酬の表記
 * @property Carbon|null $published_on 取得元が公開した日
 * @property string|null $image_url
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property-read FetchedJob $fetchedJob
 * @property-read Company $company
 * @property-read Collection|Tag[] $tags
 * @property-read Collection|JobPostingLocation[] $locations
 */
class JobPosting extends Model
{
    use HasFactory;

    public const PAGINATION_LIMIT_10 = 10;
    public const PAGINATION_LIMIT_30 = 30;

    public const RELATE_DISPLAY_LIMIT = 4;

    public const SALARY_INTERVALS = ['year', 'month', 'hour'];

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'fetched_job_id',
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
        'salary_text',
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
    public function fetchedJob(): BelongsTo
    {
        return $this->belongsTo(FetchedJob::class);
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
     * ページネーションのパターンを配列で返します。
     *
     * @return array
     * ページネーションのパターンを連想配列として返します。
     * キーには定数値、値には表示する件数を指定します。
     */
    public static function getPaginationPatterns(): array
    {
        return [
            self::PAGINATION_LIMIT_10 => 10,
            self::PAGINATION_LIMIT_30 => 30,
        ];
    }
}
