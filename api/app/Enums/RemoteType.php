<?php

namespace App\Enums;

/**
 * リモート勤務の形態。値は DB に保存し、API の id にもなるため変えない。
 */
enum RemoteType: int
{
    use HasLabel;

    case FullRemote = 1;
    case OfficeThreeDaysAWeek = 2;
    case OfficeTwoDaysAWeek = 3;
    case OfficeMonthly = 4;
    case OfficeOccasionally = 5;
    case Other = 6;

    public function label(): string
    {
        return match ($this) {
            self::FullRemote => 'フルリモート',
            self::OfficeThreeDaysAWeek => '週3回出社',
            self::OfficeTwoDaysAWeek => '週2回出社',
            self::OfficeMonthly => '月1回出社',
            self::OfficeOccasionally => '不定期出社',
            self::Other => 'その他',
        };
    }
}
