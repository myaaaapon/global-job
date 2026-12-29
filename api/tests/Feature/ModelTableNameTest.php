<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * モデルは $table を指定せず、規約の名前を使う。そのテーブルがマイグレーションで作られることを確かめる。
 * 存在の確認だけでは、別のモデルのテーブルを指定した誤りが通るため、名前も比べる。
 */
class ModelTableNameTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 対象が0件だと、データプロバイダを使うテストは skip になり成功扱いになる。置き場所を移したときに気づけるようにする。
     */
    public function test_models_are_collected(): void
    {
        $this->assertNotEmpty($this->models(), 'モデルが見つからない。移した場合は models() のパスを直す');
    }

    #[DataProvider('models')]
    public function test_table_name_follows_convention_and_table_exists(string $model): void
    {
        $table = (new $model())->getTable();

        $this->assertSame(
            Str::snake(Str::pluralStudly(class_basename($model))),
            $table,
            '$table を指定せず、規約の名前を使う。例外が必要な場合は、このテストに例外を足す'
        );
        $this->assertTrue(Schema::hasTable($table), "テーブル {$table} がマイグレーションにない");
    }

    /**
     * 追加したモデルも対象になるように、ディレクトリから一覧を作る。
     * データプロバイダはアプリの起動前に呼ばれるため、app_path() は使えない。
     *
     * @return array<string, array{string}>
     */
    public static function models(): array
    {
        $models = [];
        foreach (glob(__DIR__ . '/../../app/Models/*.php') as $file) {
            $name = basename($file, '.php');
            $models[$name] = ["App\\Models\\{$name}"];
        }

        return $models;
    }
}
