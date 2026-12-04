<?php

namespace Database\Seeders;

use App\Models\AlertStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Catálogo de estados de notificación de un pedido.
 */
class AlertStatusSeeder extends Seeder
{
    /**
     * Inserta los cuatro estados con los identificadores que utilizan las compras.
     */
    public function run(): void
    {
        DB::table('alert_statuses')->insert([
            ['id' => AlertStatus::PENDING, 'name' => 'pending'],
            ['id' => AlertStatus::SENT, 'name' => 'sent'],
            ['id' => AlertStatus::EMAIL_PENDING, 'name' => 'email_pending'],
            ['id' => AlertStatus::SMS_PENDING, 'name' => 'sms_pending'],
        ]);
    }
}
