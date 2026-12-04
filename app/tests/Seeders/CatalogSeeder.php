<?php

namespace Tests\Seeders;

use Database\Seeders\AlertStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Seeder;

/**
 * Datos de referencia que necesitan las pruebas de la API.
 */
class CatalogSeeder extends Seeder
{
    /**
     * Carga los permisos antes de los roles y añade los estados de alerta.
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            RoleSeeder::class,
            AlertStatusSeeder::class,
        ]);
    }
}
