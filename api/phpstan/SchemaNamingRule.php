<?php

namespace Tools\PHPStan;

use Illuminate\Support\Str;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleError;
use PHPStan\Rules\RuleErrorBuilder;
use ReflectionClass;
use Throwable;

/**
 * マイグレーション適用後のテーブルとカラム、およびモデルの $casts が、Laravel の規約に沿うかを報告する。
 *
 * 次は検出できない。
 * - binary 型の金額カラム
 * - テーブル名の末尾以外の単語の複数形
 * - 名前が2つの外部キーに由来せず、ほかのカラムも持つ中間テーブル
 * - 同じテーブルを2回参照する中間テーブルの名前
 * - 金額を表す語を含まない名前の金額カラム
 * - 既存のテーブルに後から付けた外部キー制約 (SQLite が保持しない) で、_id で終わらないカラム
 * - モデルがないテーブルの $casts
 *
 * @implements Rule<CollectedDataNode>
 */
class SchemaNamingRule implements Rule
{
    private const MONEY_WORDS = ['price', 'salary', 'amount', 'fee', 'cost', 'wage', 'budget', 'income', 'reward'];

    /** 金額の語を含んでいても、末尾がこれらなら金額そのものではない */
    private const NOT_MONEY_SUFFIXES = ['currency', 'type', 'unit', 'text', 'note', 'label', 'description', 'period'];

    /** 中間テーブルが、外部キーのほかに持っていてもよいカラム */
    private const PIVOT_COLUMNS = ['id', 'created_at', 'updated_at', 'deleted_at'];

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
        $migrations = [];
        $models = [];
        foreach ($node->get(NamingTargetCollector::class) as $targets) {
            foreach ($targets as [$kind, $value]) {
                if ($kind === NamingTargetCollector::MIGRATION) {
                    $migrations[$value] = $value;
                } else {
                    $models[$value] = $value;
                }
            }
        }
        if (!$migrations) {
            return [];
        }

        try {
            $tables = (new MigrationSchema())->read(array_values($migrations));
        } catch (Throwable $e) {
            return [$this->error('Cannot run migrations to check naming: ' . $e->getMessage(), reset($migrations), '')];
        }

        $errors = [];
        foreach ($tables as $name => $table) {
            $errors = array_merge($errors, $this->checkTable($name, $table), $this->checkColumns($name, $table));
        }
        foreach ($models as $model) {
            $errors = array_merge($errors, $this->checkCasts($model, $tables));
        }

        return $errors;
    }

    /**
     * @param string $name
     * @param array{file: string, columns: array<string, array{type: string, file: string}>, foreign: array<string, string>} $table
     * @return array<int, RuleError>
     */
    private function checkTable(string $name, array $table): array
    {
        if (!preg_match('/^[a-z][a-z0-9]*(_[a-z0-9]+)*$/', $name)) {
            return [$this->error("Table {$name} is not snake_case.", $table['file'], $name)];
        }

        $pivot = $this->pivotName($name, $table);
        if ($pivot !== null) {
            return $pivot === $name ? [] : [$this->error(
                "Pivot table {$name} should be named {$pivot} (singular, alphabetical order).",
                $table['file'],
                $name
            )];
        }

        return Str::plural(Str::singular($name)) === $name
            ? []
            : [$this->error("Table {$name} is not plural.", $table['file'], $name)];
    }

    /**
     * 中間テーブルなら規約の名前を返す。中間テーブルでないか、名前を決められなければ null を返す。
     *
     * @param string $name
     * @param array{columns: array<string, array{type: string, file: string}>, foreign: array<string, string>} $table
     * @return string|null
     */
    private function pivotName(string $name, array $table): ?string
    {
        /** カラムごとの、指す先の単数形の候補。外部キー制約の参照先を優先する */
        $keys = [];
        foreach (array_keys($table['columns']) as $column) {
            if (substr($column, -3) !== '_id') {
                continue;
            }
            $candidates = [substr($column, 0, -3)];
            if (isset($table['foreign'][$column])) {
                array_unshift($candidates, Str::singular($table['foreign'][$column]));
            }
            $keys[] = $candidates;
        }

        foreach ($keys as $i => $first) {
            foreach (array_slice($keys, $i + 1) as $second) {
                foreach ($first as $a) {
                    foreach ($second as $b) {
                        $composed = [$a . '_' . $b, $b . '_' . $a];
                        if (in_array($name, $composed, true) || in_array(Str::singular($name), $composed, true)) {
                            return $this->joined($a, $b);
                        }
                    }
                }
            }
        }

        $others = array_filter(array_keys($table['columns']), function (string $column) {
            return substr($column, -3) !== '_id' && !in_array($column, self::PIVOT_COLUMNS, true);
        });

        return count($keys) === 2 && !$others ? $this->joined($keys[0][0], $keys[1][0]) : null;
    }

    /**
     * @param string $a
     * @param string $b
     * @return string|null
     */
    private function joined(string $a, string $b): ?string
    {
        if ($a === $b) {
            return null;
        }
        $names = [$a, $b];
        sort($names);

        return implode('_', $names);
    }

    /**
     * @param string $tableName
     * @param array{columns: array<string, array{type: string, file: string}>, indexed: string[], foreign: array<string, string>} $table
     * @return array<int, RuleError>
     */
    private function checkColumns(string $tableName, array $table): array
    {
        $errors = [];
        foreach ($table['columns'] as $name => $column) {
            $messages = [];
            $id = "{$tableName}.{$name}";

            if (substr($name, -3) === '_id') {
                $prefix = substr($name, 0, -3);
                if (Str::singular($prefix) !== $prefix) {
                    $messages[] = "Foreign key {$id} should be named with a singular noun and _id.";
                }
                if (!in_array($name, $table['indexed'], true)) {
                    $messages[] = "Foreign key {$id} has no explicit index or unique.";
                }
            } elseif (isset($table['foreign'][$name])) {
                $messages[] = "Foreign key {$id} does not end with _id.";
            }
            if ($column['type'] === 'tinyint(1)' && !preg_match('/^(is|has)_/', $name)) {
                $messages[] = "Boolean column {$id} should start with is_ or has_.";
            }
            if ($column['type'] === 'datetime' && substr($name, -3) !== '_at') {
                $messages[] = "Datetime column {$id} should end with _at.";
            }
            if (in_array($column['type'], ['varchar', 'text'], true) && $this->isMoney($name)) {
                $messages[] = "Money column {$id} must not be a string.";
            }

            foreach ($messages as $message) {
                $errors[] = $this->error($message, $column['file'], $name);
            }
        }

        return $errors;
    }

    /**
     * @param string $column
     * @return bool
     */
    private function isMoney(string $column): bool
    {
        $words = array_map([Str::class, 'singular'], explode('_', strtolower($column)));

        return array_intersect($words, self::MONEY_WORDS) !== []
            && !in_array(end($words), self::NOT_MONEY_SUFFIXES, true);
    }

    /**
     * @param string $class
     * @param array<string, array{columns: array<string, array{type: string, file: string}>}> $tables
     * @return array<int, RuleError>
     */
    private function checkCasts(string $class, array $tables): array
    {
        $model = new $class();
        $casts = $model->getCasts();
        $dates = $model->getDates();
        $reflection = new ReflectionClass($class);

        $errors = [];
        foreach ($tables[$model->getTable()]['columns'] ?? [] as $name => $column) {
            $cast = $casts[$name] ?? null;
            /** 独自のキャストクラスは、中身を判定できないため認める */
            $custom = $cast !== null && class_exists(explode(':', $cast)[0]);
            if (in_array($column['type'], ['date', 'datetime'], true)) {
                $valid = in_array($name, $dates, true)
                    || $custom
                    || preg_match('/^(immutable_)?(date|datetime|custom_datetime)(:|$)|^timestamp$/', (string) $cast);
                $kind = 'date';
            } elseif (in_array($column['type'], ['numeric', 'float'], true)) {
                $valid = $custom || preg_match('/^(float|double|real)$|^decimal:/', (string) $cast);
                $kind = 'decimal';
            } else {
                continue;
            }
            if (!$valid) {
                $errors[] = RuleErrorBuilder::message("Model {$class} has no {$kind} cast for {$model->getTable()}.{$name}.")
                    ->file((string) $reflection->getFileName())
                    ->line((int) $reflection->getStartLine())
                    ->build();
            }
        }

        return $errors;
    }

    /**
     * 行番号は、名前が最初に引用符付きで現れる行にする。なければ1行目にする。
     *
     * @param string $message
     * @param string $file
     * @param string $name
     * @return RuleError
     */
    private function error(string $message, string $file, string $name): RuleError
    {
        $line = 1;
        foreach ((array) file($file) as $index => $text) {
            if ($name !== '' && strpos((string) $text, "'{$name}'") !== false) {
                $line = $index + 1;
                break;
            }
        }

        return RuleErrorBuilder::message($message)->file($file)->line($line)->build();
    }
}
