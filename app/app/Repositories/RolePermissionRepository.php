<?php

namespace App\Repositories;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Eloquent\Collection;

class RolePermissionRepository
{
    public function rolesWithPermissions(): Collection
    {
        return Role::query()->with('permissions:id,name')->orderBy('name')->get(['id', 'name']);
    }

    public function permissionNames(): array
    {
        return Permission::query()->orderBy('name')->pluck('name')->all();
    }

    public function lockRole(string $name): Role
    {
        return Role::query()->where('name', $name)->lockForUpdate()->firstOrFail();
    }

    public function permissionIdsByName(array $names): array
    {
        return Permission::query()->whereIn('name', $names)->orderBy('name')->sharedLock()->pluck('id', 'name')->all();
    }

    public function replacePermissions(Role $role, array $ids): void
    {
        $role->permissions()->sync($ids);
    }
}
