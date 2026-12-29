<?php

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\JobPostingLocationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 求人の勤務地。1つの求人に複数ある。
 *
 * @property int $id
 * @property int $job_posting_id
 * @property string|null $country_code ISO 3166-1 alpha-2
 * @property string|null $subdivision_code ISO 3166-2
 * @property string|null $city_name 市区町村名
 * @property string|null $latitude 緯度
 * @property string|null $longitude 経度
 * @property string $raw_location 取得元の勤務地の表記
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property-read JobPosting $jobPosting
 */
class JobPostingLocation extends Model
{
    /** @use HasFactory<JobPostingLocationFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'job_posting_id',
        'country_code',
        'subdivision_code',
        'city_name',
        'latitude',
        'longitude',
        'raw_location',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
    ];

    /**
     * @return BelongsTo<JobPosting, $this>
     */
    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class);
    }
}
