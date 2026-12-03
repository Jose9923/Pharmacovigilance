<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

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

    public function run(): void
    {
        foreach (self::NAMES as $name) {
            DB::table('permissions')->insertOrIgnore(['name' => $name]);
        }
    }
}
