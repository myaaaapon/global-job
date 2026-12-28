<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class PHPStanRulesTest extends TestCase
{
    /**
     * ルールのクラスだけでなく phpstan.neon への登録も確かめるため、実際の設定で解析します。
     *
     * @return void
     */
    public function test_phpstan_reports_violations_of_the_comment_rules(): void
    {
        $process = new Process(
            [PHP_BINARY, 'vendor/bin/phpstan', 'analyse', '--error-format=json', '--no-progress', '--memory-limit=1G', 'tests/Unit/fixtures/PhpDocViolations.php'],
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
}
