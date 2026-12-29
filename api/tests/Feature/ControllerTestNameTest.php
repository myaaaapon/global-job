<?php

namespace Tests\Feature;

use App\Http\Controllers\Controller;
use Illuminate\Routing\Controller as BaseController;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

/**
 * コントローラーの公開メソッドと、XxxControllerTest のテストが、同じ名前で1対1になることを確かめる。
 */
class ControllerTestNameTest extends TestCase
{
    /**
     * データプロバイダは使わない。対象が0件だと skip になり、成功扱いになるためである。
     */
    public function test_controller_methods_and_tests_have_the_same_names(): void
    {
        $controllers = $this->controllers();
        $this->assertNotEmpty($controllers, 'コントローラーが見つからない。移した場合は controllers() のパスを直す');

        $expected = array_map(fn ($controller) => $controller->getShortName() . 'Test.php', $controllers);
        sort($expected);
        $this->assertSame(
            $expected,
            $this->testFiles(),
            'XxxController と tests/Feature/XxxControllerTest.php は1対1にする。別の名前空間でも同じ名前のコントローラーは作らない（左がコントローラーから期待する一覧、右が実際のファイル）'
        );

        foreach ($controllers as $controller) {
            $test = 'Tests\\Feature\\' . $controller->getShortName() . 'Test';
            $this->assertTrue(class_exists($test), "{$test} がない");

            $this->assertSame(
                $this->actionNames($controller),
                $this->testNames(new ReflectionClass($test)),
                "{$test} のテストは、{$controller->getShortName()} の公開メソッドと同じ名前で1つずつ置く（左がコントローラー、右がテスト）"
            );
        }
    }

    /**
     * 追加したコントローラーも対象になるように、ディレクトリから一覧を作る。
     *
     * @return list<ReflectionClass<object>>
     */
    private function controllers(): array
    {
        $root = app_path('Http/Controllers');
        $controllers = [];
        foreach ($this->phpFiles($root) as $file) {
            $class = 'App\\Http\\Controllers\\' . str_replace('/', '\\', substr($file, 0, -4));
            $reflection = new ReflectionClass($class);
            if ($class !== Controller::class && !$reflection->isAbstract()) {
                $controllers[] = $reflection;
            }
        }

        return $controllers;
    }

    /**
     * コントローラーが消えて残ったテストにも気づけるように、テストの側からも一覧を作る。
     *
     * @return string[]
     */
    private function testFiles(): array
    {
        $files = array_values(array_filter($this->phpFiles(__DIR__), fn ($file) => str_ends_with($file, 'ControllerTest.php')));
        sort($files);

        return $files;
    }

    /**
     * .gitkeep などをクラスとして読まないように、PHP のファイルに限る。
     *
     * @return string[] ディレクトリからの相対パス
     */
    private function phpFiles(string $root): array
    {
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }

        return $files;
    }

    /**
     * 基底クラスのメソッドは除く。
     *
     * @param ReflectionClass<object> $controller
     * @return list<string>
     */
    private function actionNames(ReflectionClass $controller): array
    {
        $methods = array_filter(
            $controller->getMethods(ReflectionMethod::IS_PUBLIC),
            fn ($method) => !$method->isConstructor() && !in_array($method->class, [Controller::class, BaseController::class], true)
        );

        return $this->sortedNames($methods);
    }

    /**
     * PHPUnit がテストとして実行するメソッドのうち、このクラスに書いたもの。
     *
     * @param ReflectionClass<object> $test
     * @return list<string>
     */
    private function testNames(ReflectionClass $test): array
    {
        $methods = array_filter(
            $test->getMethods(ReflectionMethod::IS_PUBLIC),
            fn ($method) => $method->getFileName() === $test->getFileName()
                && (str_starts_with($method->getName(), 'test') || $method->getAttributes(Test::class) !== [])
        );

        return $this->sortedNames($methods);
    }

    /**
     * @param array<int, ReflectionMethod> $methods
     * @return list<string>
     */
    private function sortedNames(array $methods): array
    {
        $names = array_values(array_map(fn ($method) => $method->getName(), $methods));
        sort($names);

        return $names;
    }
}
