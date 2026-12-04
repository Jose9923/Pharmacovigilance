<?php

namespace Database\Seeders;

use App\Models\Medication;
use App\Models\OrderItem;
use Illuminate\Database\Seeder;

/**
 * Detalle de medicamentos de los pedidos de ejemplo.
 */
class OrderItemSeeder extends Seeder
{
    /**
     * Añade a cada pedido el medicamento indicado en la compra de ejemplo.
     */
    public function run(): void
    {
        foreach (OrderSeeder::PURCHASES as $purchase) {
            $medication = Medication::where($purchase['medication'])->firstOrFail();

            OrderItem::create([
                'order_id' => $purchase['id'],
                'medication_id' => $medication->id,
            ]);
        }
    }
}
