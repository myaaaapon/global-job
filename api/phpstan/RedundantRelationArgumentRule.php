<?php

namespace Tools\PHPStan;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleError;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * リレーションの省略できる引数を報告する。
 *
 * 継承先があるモデルは、省略すると継承先の外部キーが変わりうるため報告しない。
 *
 * @implements Rule<CollectedDataNode>
 */
class RedundantRelationArgumentRule implements Rule
{
    /**
     * @return string
     */
    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    /**
     * @param Node $node
     * @param Scope $scope
     * @return array<int, RuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        /** @var CollectedDataNode $node */
        $models = [];
        foreach ($node->get(NamingTargetCollector::class) as $targets) {
            foreach ($targets as [$kind, $value]) {
                if ($kind === NamingTargetCollector::MODEL) {
                    $models[] = $value;
                }
            }
        }

        $errors = [];
        foreach ($node->get(RedundantRelationArgumentCollector::class) as $candidates) {
            foreach ($candidates as [$class, $file, $line, $message]) {
                foreach ($models as $model) {
                    if (is_subclass_of($model, $class)) {
                        continue 2;
                    }
                }
                $errors[] = RuleErrorBuilder::message($message)->file($file)->line($line)->build();
            }
        }

        return $errors;
    }
}
