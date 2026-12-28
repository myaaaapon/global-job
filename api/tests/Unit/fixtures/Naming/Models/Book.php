<?php

namespace Tests\Unit\fixtures\Naming\Models;

use Illuminate\Database\Eloquent\Casts\AsStringable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * $casts とリレーションの引数の、違反する例と違反しない例である。
 */
class Book extends Model
{
    use SoftDeletes;

    /** @var array<string, string> */
    protected $casts = [
        /** 型に合わないキャストは違反する */
        'weight' => 'integer',
        'issued_on' => 'immutable_date',
        'archived_at' => 'datetime:Y-m-d',
        'tax_rate' => 'decimal:2',
        'score' => 'float',
        'total' => AsStringable::class,
        /** PHP の組み込みクラス名と同じ指定は、独自のキャストではない */
        'ratio' => 'datetime',
    ];

    /** @var string[] */
    protected $dates = ['sold_on'];

    /**
     * アクセサがあるカラムは、キャストがなくても報告しない。
     *
     * @param string|null $value
     * @return string
     */
    public function getAnnouncedOnAttribute(?string $value): string
    {
        return (string) $value;
    }

    public function redundantHasMany(): HasMany
    {
        return $this->hasMany(Review::class, 'book_id', 'id');
    }

    public function redundantHasOne(): HasOne
    {
        return $this->hasOne(Review::class, 'book_id');
    }

    public function redundantNull(): HasMany
    {
        return $this->hasMany(Review::class, null, 'id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class, 'author_id', 'id', 'author')->withDefault();
    }

    public function redundantMany(): BelongsToMany
    {
        return $this->belongsToMany(Genre::class, 'book_genre', 'book_id', 'genre_id');
    }

    public function redundantManyThrough(): HasManyThrough
    {
        return $this->hasManyThrough(Author::class, Review::class, 'book_id', 'review_id', 'id', 'id');
    }

    public function redundantOneThrough(): HasOneThrough
    {
        return $this->hasOneThrough(Author::class, Review::class, 'book_id');
    }

    public function otherForeignKey(): HasMany
    {
        return $this->hasMany(Review::class, 'work_id');
    }

    /** 末尾が既定と違うため、手前の引数は省略できない */
    public function otherLocalKey(): HasMany
    {
        return $this->hasMany(Review::class, 'book_id', 'volume');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(Author::class, 'editor');
    }

    public function otherPivot(): BelongsToMany
    {
        return $this->belongsToMany(Genre::class, 'genre_book');
    }
}
