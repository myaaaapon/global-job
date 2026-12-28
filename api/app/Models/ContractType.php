<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * 契約タイプのEloquentモデル
 *
 * @property int $id 契約タイプID
 * @property string $name 契約タイプ名
 * @property Carbon|null $created_at 作成日時
 * @property Carbon|null $updated_at 更新日時
 *
 * @property-read HasMany|Item[] $items 契約タイプに関連するアイテムを含むHasManyリレーション
 */
class ContractType extends Model
{
    use HasFactory;

    /**
     * フィルアブル属性
     *
     * @var array<int, string>
     */
    protected $fillable = ['name'];

    /**
     * 契約タイプに関連するアイテムを取得します。
     *
     * @return HasMany
     * 契約タイプに関連するアイテムを含むHasManyリレーションを返します。
     */
    public function items(): HasMany
    {
        return $this->hasMany(Item::class, 'contract_type_id', 'id');
    }
}
