<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * サイトのEloquentモデル
 *
 * @property int $id サイトID
 * @property string $name サイト名
 * @property string $home_url ホームURL
 * @property Carbon|null $created_at 作成日時
 * @property Carbon|null $updated_at 更新日時
 *
 * @property-read HasOne|Job $job JobへのHasOneリレーション
 */
class Site extends Model
{
    use HasFactory;

    /**
     * フィルアブル属性
     *
     * @var array<int, string>
     */
    protected $fillable = ['name', 'home_url'];

    /**
     * Jobへのリレーション
     *
     * @return HasOne
     * JobへのHasOneリレーションを返します。
     */
    public function job(): HasOne
    {
        return $this->hasOne(Job::class);
    }
}
