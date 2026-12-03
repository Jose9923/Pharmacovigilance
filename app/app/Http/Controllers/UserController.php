<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\PatchUserRequest;
use App\Http\Requests\ResourceIdRequest;
use App\Http\Requests\UserRequest;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class UserController extends Controller
{
    public function index(UserService $userService): JsonResponse
    {
        try {
            $users = $userService->all();

            return ApiResponse::success($users, 'Usuarios consultados');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function store(UserRequest $request, UserService $userService): JsonResponse
    {
        try {
            $user = $userService->create($request->validated(), $request->user());

            return ApiResponse::success($user, 'Usuario creado', 201);
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function show(ResourceIdRequest $request, UserService $userService): JsonResponse
    {
        try {
            $user = $userService->findOrFail((int) $request->validated('id'));

            return ApiResponse::success($user, 'Usuario consultado');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function update(ResourceIdRequest $resource, UserRequest $request, UserService $userService): JsonResponse
    {
        return $this->updateUser((int) $resource->validated('id'), $request, $userService);
    }

    public function patch(ResourceIdRequest $resource, PatchUserRequest $request, UserService $userService): JsonResponse
    {
        return $this->updateUser((int) $resource->validated('id'), $request, $userService);
    }

    private function updateUser(int $id, UserRequest|PatchUserRequest $request, UserService $userService): JsonResponse
    {
        try {
            $user = $userService->update($id, $request->validated(), $request->user());

            return ApiResponse::success($user, 'Usuario actualizado');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function destroy(ResourceIdRequest $request, UserService $userService): JsonResponse
    {
        try {
            $userService->delete((int) $request->validated('id'), $request->user());

            return ApiResponse::success(null, 'Usuario eliminado');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function login(LoginRequest $request, UserService $userService): JsonResponse
    {
        try {
            $data = $userService->login($request->validated());

            return ApiResponse::success($data, 'Sesión iniciada')
                ->header('Cache-Control', 'no-store');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function refresh(Request $request, UserService $userService): JsonResponse
    {
        try {
            $data = $userService->refresh($request->bearerToken());

            return ApiResponse::success($data, 'Token renovado')
                ->header('Cache-Control', 'no-store');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }
}
