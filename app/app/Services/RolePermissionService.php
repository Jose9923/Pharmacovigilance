<?php

namespace App\Services;

use App\Repositories\RolePermissionRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Gestiona los permisos de cada rol y restringe el alcance de las cuentas de cliente.
 */
class RolePermissionService
{
    /**
     * Define el repositorio que relaciona los roles con sus permisos.
     *
     * @param RolePermissionRepository $repository Acceso a las asignaciones entre roles y permisos.
     */
    public function __construct(private readonly RolePermissionRepository $repository)
    {
    }

    /**
     * Lista los roles con los nombres de sus permisos en orden alfabético.
     *
     * @return list<array{name: string, permissions: list<string>}>
     */
    public function roles(): array
    {
        $roles = [];

        foreach ($this->repository->rolesWithPermissions() as $role) {
            $roles[] = [
                'name' => $role->name,
                'permissions' => $role->permissions->pluck('name')->sort()->values()->all(),
            ];
        }

        return $roles;
    }

    /**
     * Lista los nombres de los permisos disponibles para asignación.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return $this->repository->permissionNames();
    }

    /**
     * Valida la selección para el rol y reemplaza sus permisos en una sola transacción.
     *
     * @param string $roleName Nombre del rol que recibirá la asignación.
     * @param list<string> $requestedPermissions Nombres de permisos que debe conservar el rol.
     *
     * @return array{name: string, permissions: list<string>}
     *
     * @throws ValidationException Si el permiso no existe o no corresponde al rol.
     */
    public function replacePermissions(string $roleName, array $requestedPermissions): array
    {
        DB::beginTransaction();

        try {
            $role = $this->repository->lockRole($roleName);
            $isCustomer = $role->name === 'cliente';
            $permissionIds = $this->repository->permissionIdsByName($requestedPermissions);

            foreach ($requestedPermissions as $permission) {
                if ($isCustomer && $permission !== 'orders.own.read') {
                    throw ValidationException::withMessages([
                        'permissions' => 'Customer accounts can only access their own orders.',
                    ]);
                }

                if (! $isCustomer && $permission === 'orders.own.read') {
                    throw ValidationException::withMessages([
                        'permissions' => 'Only the customer role can use orders.own.read.',
                    ]);
                }

                if (! isset($permissionIds[$permission])) {
                    throw ValidationException::withMessages([
                        'permissions' => 'The list contains an unknown permission.',
                    ]);
                }
            }

            $this->repository->replacePermissions($role, array_values($permissionIds));
            DB::commit();

            return ['name' => $role->name, 'permissions' => array_keys($permissionIds)];
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }
}
