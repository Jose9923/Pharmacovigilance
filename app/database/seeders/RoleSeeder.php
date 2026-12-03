<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Throwable;

class RoleSeeder extends Seeder
{
    public const NAMES = [1 => 'consulta', 2 => 'operador', 3 => 'administrador'];

    public function run(): void
    {
        $grants = [
            'consulta' => ['operations.read'],
            'operador' => ['operations.read', 'operations.write', 'alerts.send'],
            'administrador' => PermissionSeeder::NAMES,
        ];

        DB::beginTransaction();

        try {
            $this->call(PermissionSeeder::class);
            $permissionIds = DB::table('permissions')->pluck('id', 'name');

            foreach (self::NAMES as $id => $name) {
                $created = DB::table('roles')->insertOrIgnore(['id' => $id, 'name' => $name]);
                if ($created) {
                    foreach ($grants[$name] as $permission) {
                        DB::table('role_permission')->insert([
                            'role_id' => $id,
                            'permission_id' => $permissionIds[$permission],
                        ]);
                    }
                }
            }

            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }
}
