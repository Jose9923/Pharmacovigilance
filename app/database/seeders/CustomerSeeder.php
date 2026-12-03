<?php

namespace Database\Seeders;

use App\Models\Customer;
use Illuminate\Database\Seeder;

class CustomerSeeder extends Seeder
{
    public function run(): void
    {
        $examples = [
            ['Ana Maria', 'ana@example.test', '+1 202-555-0101'],
            ['Luis Antonio', 'luis@example.test', null],
            ['Marta Rodriguez', 'marta@example.test', '+1 202-555-0102'],
        ];

        foreach ($examples as [$name, $email, $phone]) {
            Customer::firstOrCreate(['email' => $email], ['name' => $name, 'phone' => $phone]);
        }
    }
}
