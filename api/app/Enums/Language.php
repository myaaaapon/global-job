<?php

namespace App\Enums;

/**
 * 求人の原文の言語。値は DB に保存し、API の id にもなるため変えない。
 */
enum Language: int
{
    use HasLabel;

    case Japanese = 1;
    case English = 2;
    case Chinese = 3;
    case Spanish = 4;
    case French = 5;
    case German = 6;
    case Italian = 7;
    case Russian = 8;
    case Korean = 9;
    case Other = 10;

    public function label(): string
    {
        return match ($this) {
            self::Japanese => '日本語',
            self::English => '英語',
            self::Chinese => '中国語',
            self::Spanish => 'スペイン語',
            self::French => 'フランス語',
            self::German => 'ドイツ語',
            self::Italian => 'イタリア語',
            self::Russian => 'ロシア語',
            self::Korean => '韓国語',
            self::Other => 'その他',
        };
    }
}
