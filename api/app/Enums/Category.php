<?php

namespace App\Enums;

/**
 * 職種。値は DB に保存し、API の id にもなるため変えない。
 */
enum Category: int
{
    use HasLabel;

    case Frontend = 1;
    case Backend = 2;
    case FullStack = 3;
    case Mobile = 4;
    case Database = 5;
    case Cloud = 6;
    case Security = 7;
    case DevOps = 8;
    case MachineLearning = 9;
    case Other = 10;

    public function label(): string
    {
        return match ($this) {
            self::Frontend => 'フロントエンドエンジニア',
            self::Backend => 'バックエンドエンジニア',
            self::FullStack => 'フルスタックエンジニア',
            self::Mobile => 'モバイルアプリエンジニア',
            self::Database => 'データベースエンジニア',
            self::Cloud => 'クラウドエンジニア',
            self::Security => 'セキュリティエンジニア',
            self::DevOps => 'DevOpsエンジニア',
            self::MachineLearning => 'AI・機械学習エンジニア',
            self::Other => 'その他',
        };
    }
}
