<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Enums\UserStatus;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Carbon\Carbon;
use Laravel\Sanctum\PersonalAccessToken;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * ユーザーのEloquentモデル
 *
 * @property int $id ユーザーID
 * @property string $name 表示名
 * @property string $email ユーザーのメールアドレス
 * @property string $password ユーザーのパスワード
 * @property UserStatus $status 利用者の区分
 * @property Carbon|null $created_at 作成日時
 * @property Carbon|null $updated_at 更新日時
 * @property Carbon|null $deleted_at 削除日時
 *
 * @property-read Collection|PersonalAccessToken[] $tokens ユーザートークンのコレクション
 * @property-read Collection|Tag[] $tags ユーザーに関連するタグのコレクション
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;
    use HasApiTokens;
    use Notifiable;
    use SoftDeletes;

    /**
     * シリアライズ時に非表示にする属性
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * キャストする属性
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'deleted_at' => 'datetime',
        'status' => UserStatus::class,
    ];

    /**
     * フィルアブル属性
     *
     * @var list<string>
     */
    protected $fillable = ['name', 'email', 'password', 'status'];

    /**
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->withTimestamps();
    }
}
