<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Catálogo de permisos que utilizan las rutas de la API.
 */
class PermissionSeeder extends Seeder
{
    public const NAMES = [
        'users.manage',
        'orders.own.read',
        'operations.read',
        'operations.write',
        'operations.delete',
        'alerts.send',
        'alerts.manage',
    ];

    /**
     * Inserta las operaciones que después se pueden asignar a los roles.
     */
    public function run(): void
    {
        foreach (self::NAMES as $name) {
            DB::table('permissions')->insert(['name' => $name]);
        }
    }
}
