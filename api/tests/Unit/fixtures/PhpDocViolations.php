<?php

namespace Tests\Unit\fixtures;

use Closure;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * PHPStanRulesTest が解析する、規約に反する例と反しない例です。違反は意図したものです。
 */
class PhpDocViolations
{
    private $noDoc;

    /** @var int */
    private $documented;

    /** */
    private $emptyProperty;

    private int $typedProperty = 0;

    private array $arrayProperty = [];

    /** @var int | \ArrayObject */
    private $spacedUnion;

    /** @var Closure(int $value, \ArrayObject $other): void */
    private $insideBrackets;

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

    public function iterableType(iterable $values): void
    {
    }

    public function objectType(object $value): void
    {
    }

    public function mixedType(mixed $value): void
    {
    }

    public function nullableType(?array $values): void
    {
    }

    public function unionType(int|array $value): void
    {
    }

    public function paginatorType(LengthAwarePaginator $page): void
    {
    }

    public function collectionType(Collection $items): void
    {
    }

    public function throwExpression(?int $value): int
    {
        return $value ?? throw new \RuntimeException();
    }

    /** @inheritDoc */
    public function inherited(array $values): array
    {
        return $values;
    }

    /**
     * @param array{
     *     id: int,
     * } $row
     * @return void
     */
    public function multiLineShape(array $row): void
    {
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
     * | --- | --- |
     *
     * @return string
     */
    public function allowed(): string
    {
        return 'http://example.com';
    }
}
