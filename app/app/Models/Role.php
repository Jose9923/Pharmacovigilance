<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Agrupa los permisos que se asignan a las cuentas de un mismo perfil.
 */
class Role extends Model
{
    public $timestamps = false;

    /**
     * Consulta los permisos concedidos al rol en la tabla role_permission.
     *
     * @return BelongsToMany<Permission, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permission');
    }
}
