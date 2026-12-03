<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public const USERNAME = 'demo.farmacia';

    public const OPERATOR_USERNAME = 'demo.operador';

    public function run(): void
    {
        $users = [
            self::USERNAME => 'consulta',
            self::OPERATOR_USERNAME => 'operador',
            'demo.admin' => 'administrador',
        ];

        foreach ($users as $username => $role) {
            User::firstOrCreate(
                ['username' => $username],
                ['role' => $role, 'password' => 'password'],
            );
        }
    }
}
