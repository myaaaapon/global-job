<?php

namespace Tools\PHPStan;

use RuntimeException;
use Throwable;

/**
 * 命名の検査でマイグレーションを実行できなかったことを、原因のファイルとともに伝える。
 */
class MigrationFailedException extends RuntimeException
{
    /** @var string */
    private $migration;

    /**
     * @param string $migration
     * @param Throwable $previous
     */
    public function __construct(string $migration, Throwable $previous)
    {
        parent::__construct($previous->getMessage(), 0, $previous);
        $this->migration = $migration;
    }

    /**
     * @return string
     */
    public function migration(): string
    {
        return $this->migration;
    }
}
