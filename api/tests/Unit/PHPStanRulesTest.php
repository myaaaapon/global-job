<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class PHPStanRulesTest extends TestCase
{
    /**
     * @return void
     */
    public function test_phpstan_reports_violations_of_the_comment_rules(): void
    {
        $messages = $this->analyse('tests/Unit/fixtures/PhpDocViolations.php');

        $expected = [
            'Property $noDoc has no PHPDoc.',
            'Method iterableType() has no PHPDoc.',
            'Method objectType() has no PHPDoc.',
            'Method mixedType() has no PHPDoc.',
            'Method nullableType() has no PHPDoc.',
            'Method unionType() has no PHPDoc.',
            'Method paginatorType() has no PHPDoc.',
            'Method collectionType() has no PHPDoc.',
            'Method throwExpression() has no PHPDoc.',
            'Property $emptyProperty has no PHPDoc.',
            'Property $arrayProperty has no PHPDoc.',
            'Import the class with use instead of a fully qualified name in PHPDoc: int | \ArrayObject',
            'Import the class with use instead of a fully qualified name in PHPDoc: Closure(int $value, \ArrayObject $other): void',
            'Method untyped() has no PHPDoc.',
            'Method emptyDoc() has no PHPDoc.',
            'Method missingTags() has no @param for $values in PHPDoc.',
            'Method missingTags() has no @return in PHPDoc.',
            'Method missingTags() has no @throws in PHPDoc.',
            'Use a /** */ comment instead of: // slash',
            'Use a /** */ comment instead of: /* block */',
            'Comment contains a decorative separator.',
            'PHPDoc type must not be wrapped in braces.',
            'PHPDoc tag @var above a method has no effect.',
            'PHPDoc tag @var does not specify variable name.',
            'Import the class with use instead of a fully qualified name in PHPDoc: int|\ArrayObject',
            'Import the class with use instead of a fully qualified name in PHPDoc: array<int, \ArrayObject>',
        ];
        sort($expected);

        $this->assertSame($expected, $messages);
    }

    /**
     * 違反しない例も同じ解析に含めるため、一覧の完全一致で誤検出がないことも確かめる。
     *
     * @return void
     */
    public function test_phpstan_reports_violations_of_the_naming_rules(): void
    {
        $messages = $this->analyse('tests/Unit/fixtures/Naming', 'tests/Unit/fixtures/Naming/phpstan.neon');

        $book = 'Tests\\Unit\\fixtures\\Naming\\Models\\Book';
        $expected = [
            'Table BadCase is not snake_case.',
            'Table person is not plural.',
            'Table publisher is not plural.',
            'Pivot table author_books should be named author_book (singular, alphabetical order).',
            'Pivot table genre_book should be named book_genre (singular, alphabetical order).',
            'Pivot table authors_genres should be named author_genre (singular, alphabetical order).',
            'Foreign key books.author_id has no explicit index or unique.',
            'Foreign key books.genres_id should be named with a singular noun and _id.',
            'Foreign key books.editor does not end with _id.',
            'Foreign key books.editor has no explicit index or unique.',
            'Boolean column books.visible should start with is_ or has_.',
            'Boolean column authors.active should start with is_ or has_.',
            'Datetime column books.released should end with _at.',
            'Datetime column books.checked should end with _at.',
            'Money column books.price must not be a string.',
            'Money column books.salary_min must not be a string.',
            'Money column books.fees must not be a string.',
            "Model {$book} has no date cast for books.released.",
            "Model {$book} has no date cast for books.checked.",
            "Model {$book} has no date cast for books.published_on.",
            "Model {$book} has no date cast for books.reviewed_at.",
            "Model {$book} has no decimal cast for books.rating.",
            "Model {$book} has no decimal cast for books.ratio.",
            "Model {$book} has no decimal cast for books.weight.",
            "Redundant argument in {$book}::redundantHasMany(): omit \$foreignKey, \$localKey of hasMany().",
            "Redundant argument in {$book}::redundantHasOne(): omit \$foreignKey of hasOne().",
            "Redundant argument in {$book}::redundantNull(): omit \$foreignKey, \$localKey of hasMany().",
            "Redundant argument in {$book}::author(): omit \$foreignKey, \$ownerKey, \$relation of belongsTo().",
            "Redundant argument in {$book}::redundantMany(): omit \$table, \$foreignPivotKey, \$relatedPivotKey of belongsToMany().",
            "Redundant argument in {$book}::redundantManyThrough(): omit \$firstKey, \$secondKey, \$localKey, \$secondLocalKey of hasManyThrough().",
            "Redundant argument in {$book}::redundantOneThrough(): omit \$firstKey of hasOneThrough().",
        ];
        sort($expected);

        $this->assertSame($expected, $messages);
    }

    /**
     * @return void
     */
    public function test_naming_rules_report_excluded_names_without_the_setting(): void
    {
        $messages = $this->analyse('tests/Unit/fixtures/Naming');

        $this->assertContains('Table legacy_record is not plural.', $messages);
        $this->assertContains('Money column books.legacy_price must not be a string.', $messages);
    }

    /**
     * @return void
     */
    public function test_naming_rules_name_the_migration_that_cannot_run(): void
    {
        $messages = $this->analyse('tests/Unit/fixtures/NamingFailure');

        $this->assertCount(1, $messages);
        $this->assertStringStartsWith('Cannot run migration 2000_01_01_000000_run_mysql_sql.php', $messages[0]);
    }

    /**
     * 命名の検査は、解析対象のマイグレーションがないと何も報告しないため、設定に残っていることを確かめる。
     *
     * @return void
     */
    public function test_migrations_are_analysed(): void
    {
        $this->assertMatchesRegularExpression(
            '#^ +- database/migrations$#m',
            (string) file_get_contents(dirname(__DIR__, 2) . '/phpstan.neon')
        );
    }

    /**
     * ルールのクラスだけでなく phpstan.neon への登録も確かめるため、実際の設定で解析する。
     *
     * @param string $path
     * @param string $configuration
     * @return string[]
     */
    private function analyse(string $path, string $configuration = 'phpstan.neon'): array
    {
        $process = new Process(
            [PHP_BINARY, 'vendor/bin/phpstan', 'analyse', '--configuration=' . $configuration, '--error-format=json', '--no-progress', '--memory-limit=1G', $path],
            dirname(__DIR__, 2)
        );
        $process->run();

        $result = json_decode($process->getOutput(), true);
        $this->assertIsArray($result, $process->getErrorOutput());
        $messages = [];
        foreach ($result['files'] as $file) {
            $messages = array_merge($messages, array_column($file['messages'], 'message'));
        }
        sort($messages);

        return $messages;
    }
}
