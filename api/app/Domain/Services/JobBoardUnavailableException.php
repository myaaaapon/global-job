<?php

namespace App\Domain\Services;

use RuntimeException;

/**
 * 取得元から求人の一覧を取得できないことを表す例外
 */
class JobBoardUnavailableException extends RuntimeException
{
}
