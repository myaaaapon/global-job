<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * ユーザーステータスのEloquentモデル
 *
 * @property int $id ステータスID
 * @property string $name ステータス名
 * @property Carbon|null $created_at 作成日時
 * @property Carbon|null $updated_at 更新日時
 *
 * @property-read HasMany|User[] $users ユーザーのコレクション
 */
class UserStatus extends Model
{
    use HasFactory;

    public const ADMIN = 1;
    public const FREE_USER = 2;
    public const PAID_USER = 3;

    /**
     * フィルアブル属性
     *
     * @var array<int, string>
     */
    protected $fillable = ['name'];

    /**
     * ユーザーのリレーション
     *
     * @return HasMany
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'status_id');
    }

    /**
     * ステータスIDの配列を取得します。
     *
     * @return array
     */
    public static function getStatusIds(): array
    {
        return [
            self::ADMIN,
            self::FREE_USER,
            self::PAID_USER,
        ];
    }
}
