<?php

namespace App\Domain\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tag extends Model
{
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
