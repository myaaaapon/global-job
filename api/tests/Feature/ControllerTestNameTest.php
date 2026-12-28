<?php

namespace Tests\Feature;

use App\Http\Controllers\Controller;
use Illuminate\Routing\Controller as BaseController;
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
     * @return ReflectionClass[]
     */
    private function controllers(): array
    {
        $root = app_path('Http/Controllers');
        $controllers = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            $class = 'App\\Http\\Controllers\\' . str_replace('/', '\\', substr($file->getPathname(), strlen($root) + 1, -4));
            $reflection = new ReflectionClass($class);
            if ($class !== Controller::class && !$reflection->isAbstract()) {
                $controllers[] = $reflection;
            }
        }

        return $controllers;
    }

    /**
     * 基底クラスのメソッドは除く。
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
     */
    private function testNames(ReflectionClass $test): array
    {
        $methods = array_filter(
            $test->getMethods(ReflectionMethod::IS_PUBLIC),
            fn ($method) => $method->getFileName() === $test->getFileName()
                && (str_starts_with($method->getName(), 'test') || preg_match('/@test\b/', (string) $method->getDocComment()))
        );

        return $this->sortedNames($methods);
    }

    private function sortedNames(array $methods): array
    {
        $names = array_values(array_map(fn ($method) => $method->getName(), $methods));
        sort($names);

        return $names;
    }
}
