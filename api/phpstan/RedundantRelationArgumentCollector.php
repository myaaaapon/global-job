<?php

namespace Tools\PHPStan;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\VerbosityLevel;
use ReflectionClass;

/**
 * リレーションの引数のうち、Laravel の既定値と同じで省略できるものを集める。
 *
 * 位置引数のため、末尾から続けて省略できるものだけが対象である。
 * trait と無名関数の中は、省略すると壊れる場合があるため対象にしない。
 * morph 系のリレーション、名前付き引数、値が定数でない引数、抽象クラス、
 * $this 以外の変数での呼び出し、大文字と小文字が違うメソッド名も検出できない。
 *
 * @implements Collector<MethodCall, array{string, string, int, string}>
 */
class RedundantRelationArgumentCollector implements Collector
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
     * @return array{string, string, int, string}|null クラス名、ファイル、行、メッセージ
     */
    public function processNode(Node $node, Scope $scope)
    {
        /** @var MethodCall $node */
        $class = $scope->getClassReflection();
        if (
            $class === null || $class->isAbstract() || $scope->isInTrait() || $scope->isInAnonymousFunction() || !$class->isSubclassOf(Model::class)
            || !$node->var instanceof Node\Expr\Variable || $node->var->name !== 'this'
            || !$node->name instanceof Node\Identifier
        ) {
            return null;
        }

        /** 引数の値。定数として読めないものは false にする */
        $values = [];
        foreach ($node->getArgs() as $arg) {
            if ($arg->name !== null || $arg->unpack) {
                return null;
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
            return null;
        }

        return [$class->getName(), $scope->getFile(), $node->getStartLine(), sprintf(
            'Redundant argument in %s::%s(): omit %s of %s().',
            $class->getName(),
            (string) $scope->getFunctionName(),
            implode(', ', $redundant),
            $name
        )];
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
        if (!is_string($class) || !is_subclass_of($class, Model::class) || (new ReflectionClass($class))->isAbstract()) {
            return null;
        }

        return new $class();
    }
}
