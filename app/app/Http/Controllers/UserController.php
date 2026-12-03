<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Http\Requests\CatalogIndexRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\PatchUserRequest;
use App\Http\Requests\ResourceIdRequest;
use App\Http\Requests\UserRequest;
use App\Services\CustomerService;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class UserController extends Controller
{
    public function customerOptions(CustomerService $customerService): JsonResponse
    {
        try {
            return ApiResponse::success($customerService->options(), 'Customers retrieved');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function index(CatalogIndexRequest $request, UserService $userService): JsonResponse
    {
        try {
            $users = $request->validated() === []
                ? $userService->all()
                : $userService->paginate($request->integer('page', 1), $request->integer('per_page', 15));

            return ApiResponse::success($users, 'Users retrieved');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function store(UserRequest $request, UserService $userService): JsonResponse
    {
        try {
            $user = $userService->create($request->validated(), $request->user());

            return ApiResponse::success($user, 'User created', 201);
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function show(ResourceIdRequest $request, UserService $userService): JsonResponse
    {
        try {
            $user = $userService->findOrFail((int) $request->validated('id'));

            return ApiResponse::success($user, 'User retrieved');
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

            return ApiResponse::success($user, 'User updated');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function destroy(ResourceIdRequest $request, UserService $userService): JsonResponse
    {
        try {
            $userService->delete((int) $request->validated('id'), $request->user());

            return ApiResponse::success(null, 'User deleted');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function login(LoginRequest $request, UserService $userService): JsonResponse
    {
        try {
            $data = $userService->login($request->validated());

            return ApiResponse::success($data, 'Signed in')
                ->header('Cache-Control', 'no-store');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function refresh(Request $request, UserService $userService): JsonResponse
    {
        try {
            $data = $userService->refresh($request->bearerToken());

            return ApiResponse::success($data, 'Token refreshed')
                ->header('Cache-Control', 'no-store');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }
}
