<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * リモートのEloquentモデル
 *
 * @property int $id リモートID
 * @property string $name リモート名
 * @property Carbon|null $created_at 作成日時
 * @property Carbon|null $updated_at 更新日時
 *
 * @property-read HasMany|Item[] $items ItemへのHasManyリレーション
 */
class Remote extends Model
{
    use HasFactory;

    /**
     * フィルアブル属性
     *
     * @var array<int, string>
     */
    protected $fillable = ['name'];

    /**
     * Itemへのリレーション
     *
     * @return HasMany
     * ItemへのHasManyリレーションを返します。
     */
    public function items(): HasMany
    {
        return $this->hasMany(Item::class, 'remote_id', 'id');
    }
}
