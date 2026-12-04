<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Throwable;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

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
