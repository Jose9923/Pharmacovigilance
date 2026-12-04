<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Roles de la plataforma y permisos iniciales de cada perfil.
 */
class RoleSeeder extends Seeder
{
    public const NAMES = [1 => 'cliente', 2 => 'operador', 3 => 'administrador'];

    /**
     * Crea los tres roles y guarda sus asignaciones de permisos en una transacción.
     */
    public function run(): void
    {
        $grants = [
            'cliente' => ['orders.own.read'],
            'operador' => ['operations.read', 'operations.write', 'alerts.send'],
            'administrador' => [
                'users.manage',
                'operations.read',
                'operations.write',
                'operations.delete',
                'alerts.send',
                'alerts.manage',
            ],
        ];

        DB::beginTransaction();

        try {
            $permissionIds = DB::table('permissions')->pluck('id', 'name');

            foreach (self::NAMES as $id => $name) {
                DB::table('roles')->insert(['id' => $id, 'name' => $name]);
                foreach ($grants[$name] as $permission) {
                    DB::table('role_permission')->insert([
                        'role_id' => $id,
                        'permission_id' => $permissionIds[$permission],
                    ]);
                }
            }

            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }
}
