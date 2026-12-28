<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ItemTag extends Model
{
    use HasFactory;

    /**
     * フィルアブル属性
     *
     * @var array<int, string>
     */
    protected $fillable = ['item_id', 'tag_id'];

    /**
     * Itemへのリレーション
     *
     * @return BelongsTo
     * ItemへのBelongsToリレーションを返します。
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * Tagへのリレーション
     *
     * @return BelongsTo
     * TagへのBelongsToリレーションを返します。
     */
    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class);
    }
}
