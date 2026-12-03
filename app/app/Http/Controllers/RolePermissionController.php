<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Http\Requests\UpdateRolePermissionsRequest;
use App\Services\RolePermissionService;
use Illuminate\Http\JsonResponse;
use Throwable;

class RolePermissionController extends Controller
{
    public function roles(RolePermissionService $service): JsonResponse
    {
        try {
            return ApiResponse::success($service->roles(), 'Roles consultados');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function permissions(RolePermissionService $service): JsonResponse
    {
        try {
            return ApiResponse::success($service->permissions(), 'Permisos consultados');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function update(UpdateRolePermissionsRequest $request, RolePermissionService $service, string $role): JsonResponse
    {
        try {
            $updated = $service->replacePermissions($role, $request->validated('permissions'));

            return ApiResponse::success($updated, 'Permisos del rol actualizados');
        } catch (Throwable $exception) {
            return $this->crudError($exception, notFoundMessage: 'Rol no encontrado');
        }
    }
}
