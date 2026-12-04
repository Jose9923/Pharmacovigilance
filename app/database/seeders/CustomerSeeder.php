<?php

namespace Database\Seeders;

use App\Models\Customer;
use Illuminate\Database\Seeder;

/**
 * Clientes de ejemplo para probar compras y canales de contacto.
 */
class CustomerSeeder extends Seeder
{
    /**
     * Crea clientes con correo y ejemplos con y sin teléfono.
     */
    public function run(): void
    {
        $examples = [
            [
                'name' => 'Jose Luis Vargas',
                'email' => 'ana@example.test',
                'phone' => '+573103708369',
            ],
            ['name' => 'Luis Antonio', 'email' => 'luis@example.test', 'phone' => null],
            ['name' => 'Marta Rodriguez', 'email' => 'marta@example.test', 'phone' => '+1 202-555-0102'],
        ];

        foreach ($examples as $customer) {
            Customer::create($customer);
        }
    }
}
