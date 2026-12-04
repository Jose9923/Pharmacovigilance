<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Cuentas de ejemplo para los perfiles cliente, operador y administrador.
 */
class UserSeeder extends Seeder
{
    public const OPERATOR_USERNAME = 'operador';

    /**
     * Vincula la cuenta cliente a su comprador y crea las dos cuentas del personal.
     */
    public function run(): void
    {
        $customer = Customer::where('email', 'ana@example.test')->firstOrFail();
        User::create([
            'username' => 'cliente',
            'role' => 'cliente',
            'password' => 'password',
            'customer_id' => $customer->id,
        ]);

        foreach ([self::OPERATOR_USERNAME, 'administrador'] as $username) {
            User::create([
                'username' => $username,
                'role' => $username,
                'password' => 'password',
            ]);
        }
    }
}
