<?php

namespace Database\Seeders;

use App\Models\Alert;
use App\Models\AlertStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Ejemplo de historial con un correo aceptado y un SMS pendiente.
 */
class AlertSeeder extends Seeder
{
    /**
     * Registra el aviso por correo de la compra de Marta y deja el SMS pendiente.
     */
    public function run(): void
    {
        $operator = User::where('username', UserSeeder::OPERATOR_USERNAME)->firstOrFail();
        $order = Order::findOrFail(OrderSeeder::MARTA_ORDER_ID);
        $medication = $order->medications()->where(MedicationSeeder::OTHER)->firstOrFail();
        $purchaseTimestamp = strtotime($order->purchase_date->format('Y-m-d H:i:s') . ' UTC');
        $sentAt = gmdate('Y-m-d H:i:s', $purchaseTimestamp + 24 * 60 * 60);

        Alert::create([
            'customer_id' => $order->customer_id,
            'order_id' => $order->id,
            'medication_id' => $medication->id,
            'channel' => 'email',
            'user_id' => $operator->id,
            'sent_at' => $sentAt,
        ]);

        $order->alert_status_id = AlertStatus::SMS_PENDING;
        $order->save();
    }
}
