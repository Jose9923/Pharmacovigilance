<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public const USERNAME = 'consulta';

    public const OPERATOR_USERNAME = 'operador';

    public function run(): void
    {
        foreach ([self::USERNAME, self::OPERATOR_USERNAME, 'administrador'] as $username) {
            User::firstOrCreate(
                ['username' => $username],
                ['role' => $username, 'password' => 'password'],
            );
        }
    }
}
