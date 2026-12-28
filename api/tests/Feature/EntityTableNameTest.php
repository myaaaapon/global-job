<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * エンティティは $table を指定せず、規約の名前を使う。そのテーブルがマイグレーションで作られることを確かめる。
 * 存在の確認だけでは、別のエンティティのテーブルを指定した誤りが通るため、名前も比べる。
 */
class EntityTableNameTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @dataProvider entities
     */
    public function test_table_name_follows_convention_and_table_exists(string $entity): void
    {
        $table = (new $entity())->getTable();

        $this->assertSame(Str::snake(Str::pluralStudly(class_basename($entity))), $table);
        $this->assertTrue(Schema::hasTable($table), "テーブル {$table} がマイグレーションにない");
    }

    /**
     * 追加したエンティティも対象になるように、ディレクトリから一覧を作る。
     * データプロバイダはアプリの起動前に呼ばれるため、app_path() は使えない。
     *
     * @return array
     */
    public function entities(): array
    {
        $entities = [];
        foreach (glob(__DIR__ . '/../../app/Domain/Entities/*.php') as $file) {
            $name = basename($file, '.php');
            $entities[$name] = ["App\\Domain\\Entities\\{$name}"];
        }

        return $entities;
    }
}
