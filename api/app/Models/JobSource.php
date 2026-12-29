<?php

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\JobSourceFactory;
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
 * @property-read Collection|JobImport[] $jobImports
 */
class JobSource extends Model
{
    /** @use HasFactory<JobSourceFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'base_url'];

    /**
     * @return HasMany<JobImport, $this>
     */
    public function jobImports(): HasMany
    {
        return $this->hasMany(JobImport::class);
    }
}
