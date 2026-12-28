<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Tag extends Model
{
    use HasFactory;

    /**
     * フィルアブル属性
     *
     * @var array<int, string>
     */
    protected $fillable = ['name'];

    /**
     * ユーザータグへのリレーション
     *
     * @return HasMany
     */
    public function userTags(): HasMany
    {
        return $this->hasMany(UserTag::class);
    }

    /**
     * アイテムタグへのリレーション
     *
     * @return HasMany
     */
    public function itemTags(): HasMany
    {
        return $this->hasMany(ItemTag::class);
    }
}
