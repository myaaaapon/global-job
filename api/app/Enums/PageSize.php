<?php

namespace App\Enums;

/**
 * 一覧の表示件数。値は API の limit として受け付ける。
 * 画面に出す名前を持たないため、HasLabel は使わない。
 */
enum PageSize: int
{
    case Ten = 10;
    case Thirty = 30;

    /**
     * @return int[]
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
