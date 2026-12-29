<?php

namespace App\Models;

use App\Enums\Language;
use Carbon\Carbon;
use Database\Factories\JobImportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * 取得した生の応答。取得元と外部 ID の組で一意になる。
 *
 * @property int $id
 * @property int $job_source_id
 * @property string $external_id 取得元が付けた求人の ID
 * @property string $url 取得元の求人ページの URL
 * @property string $payload 取得した生の応答
 * @property Language|null $language 原文の言語
 * @property Carbon|null $translation_failed_at
 * @property string|null $translation_failure_reason
 * @property string|null $suspicious_input_reason 原文に検知した不審な内容
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property-read JobSource $jobSource
 * @property-read JobPosting|null $jobPosting
 */
class JobImport extends Model
{
    /** @use HasFactory<JobImportFactory> */
    use HasFactory;

    /**
     * 翻訳の状態は翻訳バッチだけが書くため、含めない。
     *
     * @var list<string>
     */
    protected $fillable = ['job_source_id', 'external_id', 'url', 'payload', 'language'];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'language' => Language::class,
        'translation_failed_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<JobSource, $this>
     */
    public function jobSource(): BelongsTo
    {
        return $this->belongsTo(JobSource::class);
    }

    /**
     * @return HasOne<JobPosting, $this>
     */
    public function jobPosting(): HasOne
    {
        return $this->hasOne(JobPosting::class);
    }
}
