<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Order;
use Illuminate\Database\Seeder;

/**
 * Compras de ejemplo de varios clientes en fechas distintas.
 */
class OrderSeeder extends Seeder
{
    public const MARTA_ORDER_ID = 3;

    public const PURCHASES = [
        ['id' => 1, 'email' => 'ana@example.test', 'days_ago' => 5, 'medication' => MedicationSeeder::TARGET],
        ['id' => 2, 'email' => 'luis@example.test', 'days_ago' => 45, 'medication' => MedicationSeeder::TARGET],
        [
            'id' => self::MARTA_ORDER_ID,
            'email' => 'marta@example.test',
            'days_ago' => 3,
            'medication' => MedicationSeeder::OTHER,
        ],
        ['id' => 4, 'email' => 'luis@example.test', 'days_ago' => 8, 'medication' => MedicationSeeder::TARGET],
    ];

    /**
     * Crea los pedidos con fechas relativas al día de la carga para probar el filtro por lote.
     */
    public function run(): void
    {
        $now = time();
        foreach (self::PURCHASES as $purchase) {
            $customer = Customer::where('email', $purchase['email'])->firstOrFail();
            $purchaseDate = gmdate('Y-m-d', $now - $purchase['days_ago'] * 86400);

            Order::create([
                'id' => $purchase['id'],
                'customer_id' => $customer->id,
                'purchase_date' => $purchaseDate,
            ]);
        }
    }
}
