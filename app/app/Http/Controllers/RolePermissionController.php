<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Http\Requests\UpdateRolePermissionsRequest;
use App\Services\RolePermissionService;
use Illuminate\Http\JsonResponse;
use Throwable;

/**
 * Permite al administrador consultar roles y modificar sus permisos.
 */
class RolePermissionController extends Controller
{
    /**
     * Consulta los roles y los permisos asignados a cada uno.
     *
     * @param RolePermissionService $service Servicio de asignación de permisos.
     *
     * @return JsonResponse Roles con sus permisos actuales.
     */
    public function roles(RolePermissionService $service): JsonResponse
    {
        try {
            return ApiResponse::success($service->roles(), 'Roles retrieved');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Consulta el catálogo de permisos de la plataforma.
     *
     * @param RolePermissionService $service Servicio de asignación de permisos.
     *
     * @return JsonResponse Nombres de los permisos disponibles.
     */
    public function permissions(RolePermissionService $service): JsonResponse
    {
        try {
            return ApiResponse::success($service->permissions(), 'Permissions retrieved');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Sustituye la asignación de permisos del rol indicado en la ruta.
     *
     * @param UpdateRolePermissionsRequest $request Lista que sustituirá a los permisos actuales del rol.
     * @param RolePermissionService        $service Servicio de asignación de permisos.
     * @param string                       $role    Nombre del rol incluido en la ruta.
     *
     * @return JsonResponse Rol con su nueva lista de permisos.
     */
    public function update(
        UpdateRolePermissionsRequest $request,
        RolePermissionService $service,
        string $role,
    ): JsonResponse {
        try {
            $updated = $service->replacePermissions($role, $request->validated('permissions'));

            return ApiResponse::success($updated, 'Role permissions updated');
        } catch (Throwable $exception) {
            return $this->crudError($exception, notFoundMessage: 'Role not found');
        }
    }
}
