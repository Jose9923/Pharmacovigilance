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
        foreach (OrderSeeder::PURCHASES as $purchase) {
            $attributes = OrderSeeder::orderAttributes($purchase['email'], $purchase['days_ago']);
            $order = Order::where($attributes)->firstOrFail();
            $medication = Medication::where($purchase['medication'])->firstOrFail();

            OrderItem::firstOrCreate(['order_id' => $order->id, 'medication_id' => $medication->id]);
        }
    }
}
