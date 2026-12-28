<?php

namespace Tools\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Property;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleError;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * シグネチャから読み取れないことがあるのに、PHPDoc に書かれていないメソッドとプロパティを報告します。
 * PHPStan の標準の検査は PHPDoc がないことを検出しないため、追加しています。
 *
 * プロパティは、型宣言がないか、型だけでは中身が分からない場合に求めます。
 * メソッドでは、型宣言がないか、型だけでは中身が分からない引数と戻り値に @param と @return を、
 * 本体で例外を投げる場合に @throws を求めます。理由や制約の書き漏れは検出できません。
 *
 * @implements Rule<Node\Stmt>
 */
class RequirePhpDocRule implements Rule
{
    /**
     * @return string
     */
    public function getNodeType(): string
    {
        return Node\Stmt::class;
    }

    /**
     * @param Node $node
     * @param Scope $scope
     * @return array<int, RuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if ($node instanceof Property) {
            if ($node->type !== null && !$this->isVague($node->type)) {
                return [];
            }
            $doc = $node->getDocComment();

            return $doc === null || $this->isEmpty($doc->getText())
                ? [$this->error('Property $' . $node->props[0]->name->toString() . ' has no PHPDoc.')]
                : [];
        }

        if (!$node instanceof ClassMethod) {
            return [];
        }

        /** タグの正規表現と、足りないときのメッセージの組 */
        $required = [];
        foreach ($node->params as $param) {
            if ($param->type === null || $this->isVague($param->type)) {
                $name = (string) $param->var->name;
                $required['/@param\s[^\n]*\$' . preg_quote($name, '/') . '\b/'] = '@param for $' . $name;
            }
        }
        $isConstructor = in_array($node->name->toLowerString(), ['__construct', '__destruct'], true);
        if ($node->returnType === null ? !$isConstructor : $this->isVague($node->returnType)) {
            $required['/@return\s/'] = '@return';
        }
        $throw = (new NodeFinder())->findFirst($node->stmts ?? [], function (Node $child) {
            return $child instanceof Node\Stmt\Throw_ || $child instanceof Node\Expr\Throw_;
        });
        if ($throw !== null) {
            $required['/@throws\s/'] = '@throws';
        }

        if (!$required) {
            return [];
        }

        $method = 'Method ' . $node->name->toString() . '()';
        $doc = $node->getDocComment();
        if ($doc === null || $this->isEmpty($doc->getText())) {
            return [$this->error($method . ' has no PHPDoc.')];
        }
        if (stripos($doc->getText(), '@inheritdoc') !== false) {
            return [];
        }

        /** 複数行の array{} などを挟んでも引数名と対応が取れるように、括弧の中を取り除いてから探す */
        $text = $doc->getText();
        do {
            $text = (string) preg_replace('/<[^<>]*>|\{[^{}]*\}|\([^()]*\)/', '', $text, -1, $count);
        } while ($count > 0);

        $errors = [];
        foreach ($required as $pattern => $tag) {
            if (!preg_match($pattern, $text)) {
                $errors[] = $this->error($method . ' has no ' . $tag . ' in PHPDoc.');
            }
        }

        return $errors;
    }

    /**
     * @param string $docComment
     * @return bool
     */
    private function isEmpty(string $docComment): bool
    {
        return trim($docComment, "/* \t\r\n") === '';
    }

    /**
     * 要素や中身の型が、型宣言だけでは分からないかを返します。
     *
     * @param Node $type
     * @return bool
     */
    private function isVague(Node $type): bool
    {
        if ($type instanceof Node\NullableType) {
            return $this->isVague($type->type);
        }
        if ($type instanceof Node\UnionType) {
            foreach ($type->types as $inner) {
                if ($this->isVague($inner)) {
                    return true;
                }
            }

            return false;
        }

        return ($type instanceof Node\Identifier || $type instanceof Node\Name)
            && preg_match('/^(array|iterable|object|mixed)$|(Paginator|Collection)$/i', $type->toString()) === 1;
    }

    /**
     * @param string $message
     * @return RuleError
     */
    private function error(string $message): RuleError
    {
        return RuleErrorBuilder::message($message)->build();
    }
}
