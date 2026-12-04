<?php

namespace App\Repositories;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Eloquent\Collection;

/**
 * Consulta roles y permisos y guarda las asignaciones de cada rol.
 */
class RolePermissionRepository
{
    /**
     * Carga los roles por nombre junto con sus permisos asignados.
     *
     * @return Collection<int, Role>
     */
    public function rolesWithPermissions(): Collection
    {
        return Role::query()->with('permissions:id,name')->orderBy('name')->get(['id', 'name']);
    }

    /**
     * Obtiene el catálogo de nombres de permisos en orden alfabético.
     *
     * @return list<string>
     */
    public function permissionNames(): array
    {
        return Permission::query()->orderBy('name')->pluck('name')->all();
    }

    /**
     * Bloquea el rol por su nombre antes de reemplazar sus permisos.
     *
     * @param string $name Nombre del rol.
     *
     * @return Role
     */
    public function lockRole(string $name): Role
    {
        return Role::query()->where('name', $name)->lockForUpdate()->firstOrFail();
    }

    /**
     * Busca los permisos existentes y conserva un bloqueo de lectura durante la asignación.
     *
     * @param list<string> $names Nombres de permisos que se deben buscar.
     *
     * @return array<string, int> Identificadores de los permisos indexados por nombre.
     */
    public function permissionIdsByName(array $names): array
    {
        return Permission::query()->whereIn('name', $names)->orderBy('name')->sharedLock()->pluck('id', 'name')->all();
    }

    /**
     * Sincroniza los identificadores de permisos asignados al rol.
     *
     * @param Role $role Rol al que se aplicará la selección.
     * @param array<int, int> $ids Identificadores de los permisos que quedarán asociados al rol.
     *
     * @return void
     */
    public function replacePermissions(Role $role, array $ids): void
    {
        $role->permissions()->sync($ids);
    }
}
