<?php

namespace Database\Seeders;

use App\Models\Medication;
use App\Models\OrderItem;
use Illuminate\Database\Seeder;

class OrderItemSeeder extends Seeder
{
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
