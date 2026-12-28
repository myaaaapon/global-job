<?php

namespace Tools\PHPStan;

use Illuminate\Contracts\Database\Eloquent\Castable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\CastsInboundAttributes;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Str;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleError;
use PHPStan\Rules\RuleErrorBuilder;
use ReflectionClass;
use ReflectionNamedType;
use Throwable;

/**
 * マイグレーション適用後のテーブルとカラム、およびモデルの $casts が、Laravel の規約に沿うかを報告する。
 *
 * 誤った直し方を求めないことを優先し、判断できない形は報告しない。次は検出できない。
 * - テーブル名の末尾以外の単語の複数形と、user_datas のような不可算語の誤った複数形
 * - 外部キー以外のカラムを持つ中間テーブル、名前が2つの外部キーに由来しない中間テーブル、同じテーブルを2回参照する中間テーブル
 * - 外部キー制約がなく、整数型でないか、名前に対応する別のテーブルがない _id カラム (uuid、author_id、parent_id など)
 * - 複合索引の2番目以降にしかないカラムの索引不足
 * - s で終わらない複数形や3文字以下の語の _id (people_id など)
 * - 末尾が金額の語でも、金額の語に min、max、from、to が続く形でもないカラム (price_per_unit、monthly_pay、price1 など)
 * - binary 型の金額
 * - 既存のテーブルに後から付けた外部キー制約 (SQLite が保持しない) で、_id で終わらないカラム
 * - DB のドライバで分岐した中の、SQLite で実行されない変更
 * - モデルがないテーブルと、アクセサを持つカラムの $casts
 *
 * @implements Rule<CollectedDataNode>
 */
class SchemaNamingRule implements Rule
{
    private const MONEY_WORDS = ['price', 'salary', 'amount', 'fee', 'cost', 'wage', 'budget', 'income', 'reward'];

    /** 金額の語の後に続いても、金額そのものを表す語 */
    private const MONEY_BOUNDS = ['min', 'max', 'from', 'to'];

    /** 中間テーブルが、外部キーのほかに持っていてもよいカラム */
    private const PIVOT_COLUMNS = ['id', 'created_at', 'updated_at', 'deleted_at'];

    /** Laravel が作る、複数形でないテーブル */
    private const FRAMEWORK_TABLES = ['cache', 'telescope_monitoring'];

    /** @var string[] */
    private $excludes;

    /**
     * @param string[] $excludes 意図して規約と違う形にするテーブル名か「テーブル名.カラム名」
     */
    public function __construct(array $excludes)
    {
        $this->excludes = $excludes;
    }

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
        } catch (MigrationFailedException $e) {
            return [$this->error(
                'Cannot run migration ' . basename($e->migration()) . ' to check naming: ' . $e->getMessage(),
                $e->migration(),
                ''
            )];
        } catch (Throwable $e) {
            return [$this->error('Cannot prepare SQLite to check naming: ' . $e->getMessage(), reset($migrations), '')];
        }

        $errors = [];
        foreach ($tables as $name => $table) {
            if (!in_array($name, $this->excludes, true)) {
                $errors = array_merge($errors, $this->checkTable($name, $table, array_keys($tables)));
            }
            $errors = array_merge($errors, $this->checkColumns($name, $table, array_keys($tables)));
        }
        foreach ($models as $model) {
            $errors = array_merge($errors, $this->checkCasts($model, $tables));
        }

        return $errors;
    }

    /**
     * @param string $name
     * @param array{file: string, columns: array<string, array{type: string, file: string}>, foreign: array<string, array{table: string, column: string|null}>} $table
     * @param string[] $tableNames
     * @return array<int, RuleError>
     */
    private function checkTable(string $name, array $table, array $tableNames): array
    {
        if (!preg_match('/^[a-z][a-z0-9]*(_[a-z0-9]+)*$/', $name)) {
            return [$this->error("Table {$name} is not snake_case.", $table['file'], $name)];
        }

        $pivot = $this->pivotName($name, $table, $tableNames);
        if ($pivot !== null) {
            return $pivot === $name ? [] : [$this->error(
                "Pivot table {$name} should be named {$pivot} (singular, alphabetical order).",
                $table['file'],
                $name
            )];
        }

        if (in_array($name, self::FRAMEWORK_TABLES, true) || Str::plural(Str::singular($name)) === $name) {
            return [];
        }

        /** ほかのカラムを持つ中間テーブルは単数形が正しいため、外部キーに由来する名前は対象にしない */
        $prefixes = [];
        foreach (array_keys($table['columns']) as $column) {
            if (substr($column, -3) === '_id') {
                $prefixes[] = [substr($column, 0, -3)];
                if (isset($table['foreign'][$column])) {
                    $prefixes[count($prefixes) - 1][] = Str::singular($table['foreign'][$column]['table']);
                }
            }
        }
        if ($this->composedNames($name, $prefixes, false) !== null) {
            return [];
        }

        return [$this->error("Table {$name} is not plural.", $table['file'], $name)];
    }

    /**
     * 外部キーとその id・日時だけを持ち、名前が参照先の2つに由来するテーブルを中間テーブルとみなし、規約の名前を返す。
     * 明細などの独立したテーブルに改名を求めないように、条件を狭くしている。
     *
     * @param string $name
     * @param array{columns: array<string, array{type: string, file: string}>, foreign: array<string, array{table: string, column: string|null}>} $table
     * @param string[] $tableNames
     * @return string|null
     */
    private function pivotName(string $name, array $table, array $tableNames): ?string
    {
        $keys = [];
        foreach ($table['columns'] as $column => $definition) {
            $references = $this->references($name, $column, $definition['type'], $table['foreign'], $tableNames);
            if ($references !== []) {
                $candidates = substr($column, -3) === '_id' ? [substr($column, 0, -3)] : [];
                if (isset($table['foreign'][$column])) {
                    array_unshift($candidates, Str::singular($table['foreign'][$column]['table']));
                }
                $keys[] = $candidates;
            } elseif (!in_array($column, self::PIVOT_COLUMNS, true)) {
                return null;
            }
        }

        return count($keys) === 2 ? $this->composedNames($name, $keys, true) : null;
    }

    /**
     * テーブル名が2つのキーの名前を並べたものなら、単数形をアルファベット順に並べた名前を返す。
     *
     * @param string $name
     * @param array<int, string[]> $keys キーごとの、指す先の単数形の候補
     * @param bool $withPlural 複数形で並べた名前も対象にする
     * @return string|null
     */
    private function composedNames(string $name, array $keys, bool $withPlural): ?string
    {
        $expected = null;
        foreach ($keys as $i => $first) {
            foreach (array_slice($keys, $i + 1) as $second) {
                foreach ($first as $a) {
                    foreach ($second as $b) {
                        if ($a === $b) {
                            continue;
                        }
                        $sorted = [$a, $b];
                        sort($sorted);
                        $joined = implode('_', $sorted);
                        if ($joined === $name) {
                            return $name;
                        }
                        foreach ($withPlural ? [$a, Str::plural($a)] : [$a] as $x) {
                            foreach ($withPlural ? [$b, Str::plural($b)] : [$b] as $y) {
                                if ($name === "{$x}_{$y}" || $name === "{$y}_{$x}") {
                                    $expected = $expected ?? $joined;
                                }
                            }
                        }
                    }
                }
            }
        }

        return $expected;
    }

    /**
     * カラムが外部キーとして指すテーブルを返す。外部キーと判断できなければ空にする。
     * 外部の ID を外部キーと誤らないように、制約があるか、整数型で名前に対応する別のテーブルがあるものに限る。
     * users.status_id と user_statuses のように、自分の単数形を前に付けたテーブルも対応するとみなす。
     *
     * @param string $table
     * @param string $column
     * @param string $type
     * @param array<string, array{table: string, column: string|null}> $foreign
     * @param string[] $tableNames
     * @return string[]
     */
    private function references(string $table, string $column, string $type, array $foreign, array $tableNames): array
    {
        if (isset($foreign[$column])) {
            return in_array($foreign[$column]['column'], ['id', null], true) ? [$foreign[$column]['table']] : [];
        }
        if ($type !== 'integer' || substr($column, -3) !== '_id') {
            return [];
        }
        $prefix = substr($column, 0, -3);
        $plural = Str::plural($prefix);
        $names = [$prefix, $plural, Str::singular($table) . '_' . $plural];

        return array_values(array_diff(array_intersect($names, $tableNames), [$table]));
    }

    /**
     * @param string $tableName
     * @param array{columns: array<string, array{type: string, file: string}>, indexed: string[], foreign: array<string, array{table: string, column: string|null}>} $table
     * @param string[] $tableNames
     * @return array<int, RuleError>
     */
    private function checkColumns(string $tableName, array $table, array $tableNames): array
    {
        $errors = [];
        foreach ($table['columns'] as $name => $column) {
            $messages = [];
            $id = "{$tableName}.{$name}";
            if (in_array($id, $this->excludes, true)) {
                continue;
            }

            if ($this->references($tableName, $name, $column['type'], $table['foreign'], $tableNames) !== []) {
                if (substr($name, -3) !== '_id') {
                    $messages[] = "Foreign key {$id} does not end with _id.";
                } elseif ($this->isPlural(substr($name, 0, -3), $tableNames)) {
                    $messages[] = "Foreign key {$id} should be named with a singular noun and _id.";
                }
                if (!in_array($name, $table['indexed'], true)) {
                    $messages[] = "Foreign key {$id} has no explicit index or unique.";
                }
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
     * Laravel の単数形の変換は media や analysis などを誤るため、
     * 同じ名前のテーブルがあり、s で終わる4文字以上の語だけを複数形とみなす。
     *
     * @param string $prefix
     * @param string[] $tableNames
     * @return bool
     */
    private function isPlural(string $prefix, array $tableNames): bool
    {
        $words = explode('_', $prefix);
        $last = end($words);

        return in_array($prefix, $tableNames, true)
            && strlen($last) > 3
            && substr($last, -1) === 's'
            && Str::singular($prefix) !== $prefix
            && Str::plural(Str::singular($prefix)) === $prefix;
    }

    /**
     * @param string $column
     * @return bool
     */
    private function isMoney(string $column): bool
    {
        $words = array_map([Str::class, 'singular'], explode('_', strtolower($column)));
        $last = array_pop($words);
        if (in_array($last, self::MONEY_BOUNDS, true)) {
            $last = array_pop($words);
        }

        return in_array($last, self::MONEY_WORDS, true);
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
            if (in_array("{$model->getTable()}.{$name}", $this->excludes, true) || $this->hasAccessor($reflection, $name)) {
                continue;
            }
            $cast = $casts[$name] ?? null;
            /** 独自のキャストは、中身を判定できないため認める */
            $custom = $cast !== null && $this->isCustomCast(explode(':', $cast)[0]);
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
     * @param string $class
     * @return bool
     */
    private function isCustomCast(string $class): bool
    {
        foreach ([Castable::class, CastsAttributes::class, CastsInboundAttributes::class] as $contract) {
            if (is_subclass_of($class, $contract)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param ReflectionClass<object> $model
     * @param string $column
     * @return bool
     */
    private function hasAccessor(ReflectionClass $model, string $column): bool
    {
        if ($model->hasMethod('get' . Str::studly($column) . 'Attribute')) {
            return true;
        }
        $method = Str::camel($column);
        if (!$model->hasMethod($method)) {
            return false;
        }
        $type = $model->getMethod($method)->getReturnType();

        return $type instanceof ReflectionNamedType && $type->getName() === Attribute::class;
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
