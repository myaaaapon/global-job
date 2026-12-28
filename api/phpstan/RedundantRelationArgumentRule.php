<?php

namespace Tools\PHPStan;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleError;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\VerbosityLevel;

/**
 * リレーションの引数のうち、Laravel の既定値と同じで省略できるものを報告する。
 *
 * 位置引数のため、末尾から続けて省略できるものだけが対象である。
 * morph 系のリレーション、名前付き引数、値が定数でない引数、抽象クラスは検出できない。
 *
 * @implements Rule<MethodCall>
 */
class RedundantRelationArgumentRule implements Rule
{
    /**
     * @return string
     */
    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    /**
     * @param Node $node
     * @param Scope $scope
     * @return array<int, RuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        /** @var MethodCall $node */
        $class = $scope->getClassReflection();
        if (
            $class === null || $class->isAbstract() || !$class->isSubclassOf(Model::class)
            || !$node->var instanceof Node\Expr\Variable || $node->var->name !== 'this'
            || !$node->name instanceof Node\Identifier
        ) {
            return [];
        }

        /** 引数の値。定数として読めないものは false にする */
        $values = [];
        foreach ($node->getArgs() as $arg) {
            if ($arg->name !== null || $arg->unpack) {
                return [];
            }
            $type = $scope->getType($arg->value);
            if ($type instanceof ConstantStringType) {
                $values[] = $type->getValue();
            } else {
                $values[] = $type->describe(VerbosityLevel::value()) === 'null' ? null : false;
            }
        }

        $name = $node->name->toString();
        $defaults = $this->defaults($name, $class->getName(), $values, (string) $scope->getFunctionName());
        $redundant = [];
        for ($i = count($values) - 1; $i >= 0; $i--) {
            if (!isset($defaults[$i]) || ($values[$i] !== null && $values[$i] !== $defaults[$i][1])) {
                break;
            }
            array_unshift($redundant, '$' . $defaults[$i][0]);
        }
        if (!$redundant) {
            return [];
        }

        return [RuleErrorBuilder::message(sprintf(
            'Redundant argument in %s::%s(): omit %s of %s().',
            $class->getName(),
            (string) $scope->getFunctionName(),
            implode(', ', $redundant),
            $name
        ))->build()];
    }

    /**
     * 省略できる引数の位置ごとに、引数名と既定値を返す。
     *
     * @param string $relation
     * @param string $class
     * @param array<int, string|false|null> $values
     * @param string $method
     * @return array<int, array{string, string}>
     */
    private function defaults(string $relation, string $class, array $values, string $method): array
    {
        $related = $this->model($values[0] ?? null);
        if ($related === null) {
            return [];
        }
        $parent = new $class();

        switch ($relation) {
            case 'hasOne':
            case 'hasMany':
                return [
                    1 => ['foreignKey', $parent->getForeignKey()],
                    2 => ['localKey', $parent->getKeyName()],
                ];
            case 'belongsTo':
                $as = is_string($values[3] ?? null) ? $values[3] : $method;

                return [
                    1 => ['foreignKey', Str::snake($as) . '_' . $related->getKeyName()],
                    2 => ['ownerKey', $related->getKeyName()],
                    3 => ['relation', $method],
                ];
            case 'belongsToMany':
                return [
                    1 => ['table', $parent->joiningTable(get_class($related), $related)],
                    2 => ['foreignPivotKey', $parent->getForeignKey()],
                    3 => ['relatedPivotKey', $related->getForeignKey()],
                    4 => ['parentKey', $parent->getKeyName()],
                    5 => ['relatedKey', $related->getKeyName()],
                    6 => ['relation', $method],
                ];
            case 'hasOneThrough':
            case 'hasManyThrough':
                $through = $this->model($values[1] ?? null);

                return $through === null ? [] : [
                    2 => ['firstKey', $parent->getForeignKey()],
                    3 => ['secondKey', $through->getForeignKey()],
                    4 => ['localKey', $parent->getKeyName()],
                    5 => ['secondLocalKey', $through->getKeyName()],
                ];
            default:
                return [];
        }
    }

    /**
     * @param string|false|null $class
     * @return Model|null
     */
    private function model($class): ?Model
    {
        if (!is_string($class) || !is_subclass_of($class, Model::class)) {
            return null;
        }

        return new $class();
    }
}
