<?php

namespace Database\Seeders;

use App\Models\Medication;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Seeder;

class OrderItemSeeder extends Seeder
{
    public function run(): void
    {
        $purchases = [
            'ana@example.test' => MedicationSeeder::TARGET,
            'luis@example.test' => MedicationSeeder::TARGET,
            'marta@example.test' => MedicationSeeder::OTHER,
        ];

        foreach ($purchases as $email => $medicationAttributes) {
            $order = Order::where(OrderSeeder::orderAttributes($email))->firstOrFail();
            $medication = Medication::where($medicationAttributes)->firstOrFail();

            OrderItem::firstOrCreate(['order_id' => $order->id, 'medication_id' => $medication->id]);
        }
    }
}
