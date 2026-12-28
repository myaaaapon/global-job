<?php

namespace Tools\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Property;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * PHPDoc のないメソッドとプロパティを報告します。
 * PHPStan の標準の検査は型の宣言があれば通り、PHPDoc がないことは検出しないため、追加しています。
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
     * @return array<int, \PHPStan\Rules\RuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if ($node instanceof ClassMethod) {
            $name = 'Method ' . $node->name->toString() . '()';
        } elseif ($node instanceof Property) {
            $name = 'Property $' . $node->props[0]->name->toString();
        } else {
            return [];
        }

        if ($node->getDocComment() !== null) {
            return [];
        }

        return [RuleErrorBuilder::message($name . ' has no PHPDoc.')->build()];
    }
}
