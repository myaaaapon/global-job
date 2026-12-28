<?php

namespace Tools\PHPStan;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * マイグレーションをメモリ上の SQLite で実行し、適用後のスキーマを読み取る。
 *
 * 構文ではなく適用後の状態を見るのは、後から追加したマイグレーションで直した違反を消すためである。
 */
class MigrationSchema
{
    /**
     * @param string[] $files
     * @return array<string, array{file: string, columns: array<string, array{type: string, file: string}>, indexed: string[], foreign: array<string, array{table: string, column: string|null}>}>
     * @throws MigrationFailedException
     */
    public function read(array $files): array
    {
        /** ファイル名の日付順が適用順になる */
        usort($files, function (string $a, string $b) {
            return strcmp(basename($a), basename($b));
        });

        $original = config('database');
        $this->purge();
        /** マイグレーションが接続名を指定しても、実在の DB に接続しないようにすべて差し替える */
        $memory = ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''];
        config([
            'database.default' => 'sqlite',
            'database.connections' => array_fill_keys(
                array_merge(array_keys($original['connections']), ['sqlite']),
                $memory
            ),
        ]);

        try {
            /** 接続名を指定したマイグレーションの結果も読めるように、同じメモリ上の DB を共有する */
            $pdo = DB::connection('sqlite')->getPdo();
            foreach (array_keys($original['connections']) as $name) {
                DB::connection($name)->setPdo($pdo)->setReadPdo($pdo);
            }

            $migrator = app('migrator');
            $migrator->setConnection('sqlite');
            $migrator->getRepository()->createRepository();

            $tables = [];
            foreach ($files as $file) {
                try {
                    $migrator->run([$file]);
                } catch (Throwable $e) {
                    throw new MigrationFailedException($file, $e);
                }
                $tables = $this->inspect($tables, $file);
            }

            return $tables;
        } finally {
            $this->purge();
            config(['database' => $original]);
        }
    }

    /**
     * @return void
     */
    private function purge(): void
    {
        foreach (array_keys(DB::getConnections()) as $name) {
            DB::purge($name);
        }
    }

    /**
     * 現在のスキーマを読み取る。テーブルとカラムには、最初に現れたマイグレーションを記録する。
     *
     * @param array<string, array<string, mixed>> $previous
     * @param string $file
     * @return array<string, array{file: string, columns: array<string, array{type: string, file: string}>, indexed: string[], foreign: array<string, array{table: string, column: string|null}>}>
     */
    private function inspect(array $previous, string $file): array
    {
        $tables = [];
        $names = DB::select("select name from sqlite_master where type = 'table' and name not in ('migrations', 'sqlite_sequence')");
        foreach ($names as $row) {
            $table = $row->name;
            $columns = [];
            $indexed = [];
            foreach (DB::select("pragma table_info(\"{$table}\")") as $column) {
                $columns[$column->name] = [
                    'type' => strtolower($column->type),
                    'file' => $previous[$table]['columns'][$column->name]['file'] ?? $file,
                ];
                if ((int) $column->pk === 1) {
                    $indexed[] = $column->name;
                }
            }
            /** 複合索引は、何番目の列でも索引があるとみなす */
            foreach (DB::select("pragma index_list(\"{$table}\")") as $index) {
                $indexed = array_merge($indexed, array_column(DB::select("pragma index_info(\"{$index->name}\")"), 'name'));
            }
            $foreign = [];
            foreach (DB::select("pragma foreign_key_list(\"{$table}\")") as $key) {
                $foreign[$key->from] = ['table' => $key->table, 'column' => $key->to];
            }
            $tables[$table] = [
                'file' => $previous[$table]['file'] ?? $file,
                'columns' => $columns,
                'indexed' => $indexed,
                'foreign' => $foreign,
            ];
        }

        return $tables;
    }
}
