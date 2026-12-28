<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * 言語のEloquentモデル
 *
 * @property int $id 言語ID
 * @property string $name 言語名
 *
 * @property-read HasMany|HtmlTag[] $htmlTags HtmlTagへのHasManyリレーション
 */
class Language extends Model
{
    use HasFactory;

    /**
     * フィルアブル属性
     *
     * @var array<int, string>
     */
    protected $fillable = ['name'];

    /**
     * HtmlTagへのリレーション
     *
     * @return HasMany
     * HtmlTagへのHasManyリレーションを返します。
     */
    public function htmlTags(): HasMany
    {
        return $this->hasMany(HtmlTag::class, 'language_id', 'id');
    }
}
