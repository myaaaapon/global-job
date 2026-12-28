<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * ユーザータグのEloquentモデル
 *
 * @property int $id タグID
 * @property int $user_id ユーザーID
 * @property int $tag_id タグID
 * @property Carbon|null $created_at 作成日時
 * @property Carbon|null $updated_at 更新日時
 *
 * @property-read BelongsTo|User $user ユーザーへのリレーション
 * @property-read BelongsTo|Tag $tag タグへのリレーション
 */
class UserTag extends Model
{
    use HasFactory;

    /**
     * フィルアブル属性
     *
     * @var array<int, string>
     */
    protected $fillable = ['user_id', 'tag_id'];

    /**
     * ユーザーへのリレーション
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * タグへのリレーション
     *
     * @return BelongsTo
     */
    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class);
    }
}
