<?php

namespace App\Enums;

/**
 * 契約形態。値は DB に保存し、API の id にもなるため変えない。
 */
enum ContractType: int
{
    use HasLabel;

    case Outsourcing = 1;
    case FullTime = 2;
    case FixedTerm = 3;
    case PartTime = 4;
    case Internship = 5;
    case Freelance = 6;
    case Other = 7;

    public function label(): string
    {
        return match ($this) {
            self::Outsourcing => '業務委託',
            self::FullTime => '正社員',
            self::FixedTerm => '契約社員',
            self::PartTime => 'パート・アルバイト',
            self::Internship => 'インターン',
            self::Freelance => 'フリーランス',
            self::Other => 'その他',
        };
    }
}
