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

    public function replacePermissions(string $roleName, array $requestedPermissions): array
    {
        DB::beginTransaction();

        try {
            $role = $this->repository->lockRole($roleName);
            $isCustomer = $role->name === 'cliente';
            $permissionIds = $this->repository->permissionIdsByName($requestedPermissions);

            foreach ($requestedPermissions as $permission) {
                if ($isCustomer && $permission !== 'orders.own.read') {
                    throw ValidationException::withMessages(['permissions' => 'Customer accounts can only access their own orders.']);
                }

                if (! $isCustomer && $permission === 'orders.own.read') {
                    throw ValidationException::withMessages(['permissions' => 'Only the customer role can use orders.own.read.']);
                }

                if (! isset($permissionIds[$permission])) {
                    throw ValidationException::withMessages(['permissions' => 'The list contains an unknown permission.']);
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
