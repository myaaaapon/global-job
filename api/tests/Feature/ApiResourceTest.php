<?php

namespace Tests\Feature;

use App\Http\Controllers\UserController;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Route;
use ReflectionMethod;
use Tests\TestCase;

/**
 * データを返す API が、応答を Resource で組み立てていることを確認する。
 */
class ApiResourceTest extends TestCase
{
    /**
     * データを持たず、決まったメッセージかトークンだけを返すもの。
     */
    private const WITHOUT_RESOURCE = [
        UserController::class . '@store',
        UserController::class . '@login',
        UserController::class . '@update',
        UserController::class . '@destroy',
        UserController::class . '@logout',
    ];

    public function test_data_endpoints_return_resources(): void
    {
        $checked = 0;

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $action = $route->getActionName();
            if (!str_starts_with($route->uri(), 'api/') || in_array($action, self::WITHOUT_RESOURCE, true)) {
                continue;
            }

            $type = (string) (new ReflectionMethod(...explode('@', $action)))->getReturnType();
            $this->assertTrue(is_subclass_of($type, JsonResource::class), "{$action} が Resource を返していない");
            $checked++;
        }

        $this->assertGreaterThan(0, $checked);
    }
}
