<?php

namespace App\Http\Controllers;

use App\Actions\User\DestroyAction;
use App\Actions\User\LoginAction;
use App\Actions\User\LogoutAction;
use App\Actions\User\ShowAction;
use App\Actions\User\StoreAction;
use App\Actions\User\UpdateAction;
use Illuminate\Http\Response;
use App\Http\Requests\CreateUserRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class UserController extends Controller
{
    /**
     * ユーザーをログインさせる。
     *
     * @param  LoginRequest  $request
     * @param  LoginAction  $action
     * @return JsonResponse JSONレスポンス
     */
    public function login(LoginRequest $request, LoginAction $action): JsonResponse
    {
        $token = $action($request->email, $request->password);
        if ($token) {
            return response()->json(['token' => $token], Response::HTTP_OK);
        }
        return response()->json('User unauthorized', Response::HTTP_UNAUTHORIZED);
    }

    /**
     * ユーザーをログアウトする。
     *
     * @param  LogoutAction  $action
     * @return JsonResponse JSONレスポンス
     */
    public function logout(LogoutAction $action): JsonResponse
    {
        $action();
        return response()->json(['message' => 'Logout successfully'], Response::HTTP_OK);
    }

    /**
     * ユーザーを作成する。
     *
     * @param  CreateUserRequest $request
     * @param  StoreAction $action
     * @return JsonResponse JSONレスポンス
     */
    public function store(CreateUserRequest $request, StoreAction $action): JsonResponse
    {
        $tagIds = $request->input('tag', []);
        $tagIds = array_map(fn ($tag) => $tag['id'], $tagIds);

        $action(
            $request->name,
            $request->email,
            $request->password,
            $tagIds
        );
        return response()->json(['message' => 'Create successfully'], Response::HTTP_OK);
    }

    /**
     * ユーザー情報を取得する。
     *
     * @param  ShowAction $action
     * @return UserResource ユーザー情報のリソース
     */
    public function show(ShowAction $action): UserResource
    {
        $user = $action();

        return new UserResource($user);
    }

    /**
     * ユーザー情報を更新する。
     *
     * @param  UpdateUserRequest $request
     * @param  UpdateAction $action
     * @return JsonResponse JSONレスポンス
     */
    public function update(UpdateUserRequest $request, UpdateAction $action): JsonResponse
    {
        $request->user()->id;
        $tagIds = $request->input('tag', []);
        $tagIds = array_map(fn ($tag) => $tag['id'], $tagIds);

        $action(
            $request->name,
            $request->email,
            $request->password,
            $tagIds
        );
        return response()->json(['message' => 'Update successfully'], Response::HTTP_OK);
    }

    /**
     * ユーザーを削除する。
     *
     * @param  DestroyAction $action
     * @return JsonResponse JSONレスポンス
     * @throws ModelNotFoundException モデルが見つからなかった場合の例外
     */
    public function destroy(DestroyAction $action): JsonResponse
    {
        $action();
        return response()->json(['message' => 'Delete successfully'], Response::HTTP_OK);
    }
}
