<?php

namespace Tests\Unit\fixtures\Naming\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 使うモデルによって既定の外部キーが変わるため、報告しない。
 */
trait HasNotes
{
    public function notes(): HasMany
    {
        return $this->hasMany(Author::class, 'review_id');
    }
}
