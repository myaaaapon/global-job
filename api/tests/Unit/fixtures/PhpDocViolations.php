<?php

namespace Tests\Unit\fixtures;

/**
 * PHPStanRulesTest が解析する、規約に反する例と反しない例です。違反は意図したものです。
 */
class PhpDocViolations
{
    private $noDoc;

    /** @var int */
    private $documented;

    public function __construct(private int $promoted)
    {
    }

    public function typed(int $value): int
    {
        return $value;
    }

    public function untyped($value): int
    {
        return 1;
    }

    /** */
    public function emptyDoc(array $values): void
    {
    }

    /**
     * タグがありません。
     */
    public function missingTags(array $values): array
    {
        throw new \RuntimeException();
    }

    // slash
    /* block */
    /** ===== 見出し ===== */
    /** @var {int} */
    /** @var int|\ArrayObject */
    /** @var array<int, \ArrayObject> */

    /**
     * 違反ではない例です。a === b と、\n を含む説明と、表の区切りを書きます。
     * |---|---|
     *
     * @return string
     */
    public function allowed(): string
    {
        return 'http://example.com';
    }
}
