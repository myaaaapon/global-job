<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use App\Http\Requests\CreateUserRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Application\Contracts\UserUseCaseInterface as UserUseCase;
use Illuminate\Http\JsonResponse;

class UserController extends Controller
{
    /**
     * @param UserUseCase $userUseCase
     */
    public function __construct(private UserUseCase $userUseCase) {}

    /**
     * ユーザーをログインさせる。
     *
     * @param  \App\Http\Requests\LoginRequest  $request
     * @return \Illuminate\Http\JsonResponse JSONレスポンス
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $token = $this->userUseCase->login($request->email, $request->password);
        if ($token) {
            return response()->json(['token' => $token], Response::HTTP_OK);
        }
        return response()->json('User unauthorized', Response::HTTP_UNAUTHORIZED);
    }

    /**
     * ユーザーをログアウトする。
     *
     * @return \Illuminate\Http\JsonResponse JSONレスポンス
     */
    public function logout(): JsonResponse
    {
        $this->userUseCase->logout();
        return response()->json(['message' => 'Logout successfully'], Response::HTTP_OK);
    }

    /**
     * ユーザーを作成する。
     *
     * @param  CreateUserRequest $request
     * @return \Illuminate\Http\JsonResponse JSONレスポンス
     */
    public function store(CreateUserRequest $request): JsonResponse
    {
        $tagIds = $request->input('tag', []);
        $tagIds = array_map(fn ($tag) => $tag['id'], $tagIds);

        $this->userUseCase->createUser(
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
     * @return UserResource ユーザー情報のリソース
     */
    public function show(): UserResource
    {
        $user = $this->userUseCase->getUserWithMatchingItems();

        return new UserResource($user);
    }

    /**
     * ユーザー情報を更新する。
     *
     * @param  UpdateUserRequest $request
     * @return \Illuminate\Http\JsonResponse JSONレスポンス
     */
    public function update(UpdateUserRequest $request): JsonResponse
    {
        $request->user()->id;
        $tagIds = $request->input('tag', []);
        $tagIds = array_map(fn ($tag) => $tag['id'], $tagIds);

        $this->userUseCase->updateUser(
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
     * @return \Illuminate\Http\JsonResponse JSONレスポンス
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException モデルが見つからなかった場合の例外
     */
    public function destroy(): JsonResponse
    {
        $this->userUseCase->deleteUser();
        return response()->json(['message' => 'Delete successfully'], Response::HTTP_OK);
    }
}
