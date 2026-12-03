<?php

namespace App\Services;

use App\Repositories\RolePermissionRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class RolePermissionService
{
    public function __construct(private readonly RolePermissionRepository $repository) {}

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

    public function permissions(): array
    {
        return $this->repository->permissionNames();
    }

    public function replacePermissions(string $roleName, array $names): array
    {
        DB::beginTransaction();

        try {
            $role = $this->repository->lockRole($roleName);
            $idsByName = $this->repository->permissionIdsByName($names);
            $found = array_keys($idsByName);

            if (array_diff($names, $found)) {
                throw ValidationException::withMessages(['permissions' => 'La lista contiene un permiso desconocido.']);
            }

            $this->repository->replacePermissions($role, array_values($idsByName));
            DB::commit();

            return ['name' => $role->name, 'permissions' => $found];
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }
}
