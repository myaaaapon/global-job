<?php

namespace Tests\Feature;

use App\Actions\Job\IndexAction;
use App\Actions\User\LoginAction;
use App\Actions\User\StoreAction;
use App\Actions\User\UpdateAction;
use App\Http\Requests\User\StoreRequest;
use App\Http\Requests\Job\IndexRequest;
use App\Http\Requests\User\LoginRequest;
use App\Http\Requests\User\UpdateRequest;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\TestCase;

/**
 * 検証済みの値を配列で受け取るアクションは、キーの綴りを誤っても null になるだけで失敗しない。
 * rules() のキーと、アクションのソースが読むキーが一致することを確かめる。
 */
class ActionInputKeysTest extends TestCase
{
    /**
     * @param string[] $unused 検証するが、アクションが使わないキー
     * @param class-string $action
     * @param class-string<IndexRequest|StoreRequest|UpdateRequest|LoginRequest> $request
     */
    #[DataProvider('actions')]
    public function test_action_reads_the_keys_of_its_request(string $action, string $request, array $unused): void
    {
        $form = new $request();
        $form->setUserResolver(fn () => (new User())->forceFill(['id' => 1]));
        /** array_diff は添字を飛ばしたまま返し、PHPUnit 12 は添字の違いも不一致にするため、振り直す */
        $expected = array_values(array_diff(
            array_unique(array_map(fn (string $key) => explode('.', $key)[0], array_keys($form->rules()))),
            $unused
        ));

        $method = new ReflectionMethod($action, '__invoke');
        $variable = '\$' . $method->getParameters()[0]->getName() . '\b';
        /** 宣言の行を除いた、メソッドの本体 */
        $body = implode('', array_slice(
            file($method->getFileName()),
            $method->getStartLine(),
            $method->getEndLine() - $method->getStartLine()
        ));
        preg_match_all("/{$variable}\\['(\\w+)'\\]/", $body, $matches);

        $this->assertEqualsCanonicalizing($expected, array_values(array_unique($matches[1])));
        $this->assertSame(
            count($matches[0]),
            preg_match_all("/{$variable}/", $body),
            'キーを指定せずに配列を使うと、読むキーを確かめられない'
        );
    }

    /**
     * @return array<string, array{class-string, class-string<IndexRequest|StoreRequest|UpdateRequest|LoginRequest>, list<string>}>
     */
    public static function actions(): array
    {
        return [
            'job index' => [IndexAction::class, IndexRequest::class, []],
            /** status は必須だが保存には使わない（#13） */
            'user store' => [StoreAction::class, StoreRequest::class, ['status']],
            'user update' => [UpdateAction::class, UpdateRequest::class, ['status']],
            'user login' => [LoginAction::class, LoginRequest::class, []],
        ];
    }
}
