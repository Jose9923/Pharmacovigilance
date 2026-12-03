<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public const OPERATOR_USERNAME = 'operador';

    public function run(): void
    {
        $customer = Customer::where('email', 'ana@example.test')->firstOrFail();
        User::firstOrCreate(
            ['username' => 'cliente'],
            ['role' => 'cliente', 'password' => 'password', 'customer_id' => $customer->id],
        );

        foreach ([self::OPERATOR_USERNAME, 'administrador'] as $username) {
            User::firstOrCreate(
                ['username' => $username],
                ['role' => $username, 'password' => 'password'],
            );
        }
    }
}
