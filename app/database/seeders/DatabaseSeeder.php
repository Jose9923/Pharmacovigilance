<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Coordina la carga de datos de ejemplo de la plataforma.
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Carga los catálogos, las cuentas, las compras y su historial en una transacción.
     */
    public function run(): void
    {
        DB::beginTransaction();

        try {
            $this->call([
                PermissionSeeder::class,
                RoleSeeder::class,
                AlertStatusSeeder::class,
                CustomerSeeder::class,
                UserSeeder::class,
                MedicationSeeder::class,
                OrderSeeder::class,
                OrderItemSeeder::class,
                AlertSeeder::class,
            ]);
            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }
}
