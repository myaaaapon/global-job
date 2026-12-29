<?php

namespace App\Enums;

/**
 * 利用者の区分。値は DB に保存し、API の id にもなるため変えない。
 */
enum UserStatus: int
{
    use HasLabel;

    case Admin = 1;
    case Free = 2;
    case Paid = 3;

    public function label(): string
    {
        return match ($this) {
            self::Admin => '管理者',
            self::Free => '無料ユーザー',
            self::Paid => '有料ユーザー',
        };
    }
}
