<?php

namespace Database\Seeders;

use App\Models\Customer;
use Illuminate\Database\Seeder;

class CustomerSeeder extends Seeder
{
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
            Customer::firstOrCreate(['email' => $customer['email']], $customer);
        }
    }
}
