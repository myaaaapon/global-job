<?php

namespace App\Domain\Services;

use RuntimeException;

/**
 * 翻訳サービスを呼び出せないことを表す例外。
 * QueryException も RuntimeException のため、DB の失敗と区別して受けるために分けている。
 */
class TranslatorUnavailableException extends RuntimeException
{
}
