<?php

namespace Tests\Unit\fixtures\Naming\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Genre extends Model
{
    use HasNotes;

    /** 継承先では既定の外部キーが変わるため、報告しない */
    public function authors(): HasMany
    {
        return $this->hasMany(Author::class, 'genre_id');
    }
}
