<?php

namespace App\Enums;

/**
 * 求人一覧の並び順。値は API の sort として受け付ける。
 * 画面に出す名前を持たないため、HasLabel は使わない。
 */
enum JobSort: string
{
    case New = 'new';
    case High = 'high';
    case Low = 'low';

    /**
     * @return string[]
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
