<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 求人の取得元
 *
 * @property int $id
 * @property string $name 取得元の名前
 * @property string $base_url 取得元サイトの起点の URL
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property-read Collection|FetchedJob[] $fetchedJobs
 */
class JobSource extends Model
{
    use HasFactory;

    /**
     * @var array<int, string>
     */
    protected $fillable = ['name', 'base_url'];

    /**
     * @return HasMany
     */
    public function fetchedJobs(): HasMany
    {
        return $this->hasMany(FetchedJob::class);
    }
}
