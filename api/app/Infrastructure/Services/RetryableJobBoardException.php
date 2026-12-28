<?php

namespace App\Infrastructure\Services;

use App\Domain\Services\JobBoardUnavailableException;

/**
 * 時間を置けば取得できる可能性がある失敗を表す例外
 */
class RetryableJobBoardException extends JobBoardUnavailableException
{
}
