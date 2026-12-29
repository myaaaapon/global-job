<?php

namespace Tools\PHPStan;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\InClassNode;

/**
 * SchemaNamingRule が検査の対象にする、解析中のマイグレーションとモデルを集める。
 *
 * @implements Collector<InClassNode, array{string, string}>
 */
class NamingTargetCollector implements Collector
{
    public const MIGRATION = 'migration';

    public const MODEL = 'model';

    /**
     * @return string
     */
    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    /**
     * @param Node $node
     * @param Scope $scope
     * @return array{string, string}|null 種類と、マイグレーションはファイル、モデルはクラス名
     */
    public function processNode(Node $node, Scope $scope)
    {
        $class = $scope->getClassReflection();
        if ($class === null || $class->isAbstract()) {
            return null;
        }
        if ($class->isSubclassOf(Migration::class)) {
            return [self::MIGRATION, $scope->getFile()];
        }

        return $class->isSubclassOf(Model::class) ? [self::MODEL, $class->getName()] : null;
    }
}
