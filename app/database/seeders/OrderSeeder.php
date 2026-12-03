<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Seeder;

class OrderSeeder extends Seeder
{
    public const PURCHASES = [
        ['email' => 'ana@example.test', 'days_ago' => 5, 'medication' => MedicationSeeder::TARGET],
        ['email' => 'luis@example.test', 'days_ago' => 45, 'medication' => MedicationSeeder::TARGET],
        ['email' => 'marta@example.test', 'days_ago' => 3, 'medication' => MedicationSeeder::OTHER],
        ['email' => 'luis@example.test', 'days_ago' => 8, 'medication' => MedicationSeeder::TARGET],
    ];

    public function run(): void
    {
        foreach (self::PURCHASES as $purchase) {
            Order::firstOrCreate(self::orderAttributes($purchase['email'], $purchase['days_ago']));
        }
    }

    public static function orderAttributes(string $customerEmail, int $daysAgo): array
    {
        $customer = Customer::where('email', $customerEmail)->firstOrFail();
        $demoUser = User::where('username', UserSeeder::OPERATOR_USERNAME)->firstOrFail();
        // La fecha de la primera carga permite encontrar el mismo pedido al repetir el seeder.
        $demoDate = $demoUser->created_at->format('Y-m-d');
        $purchaseTimestamp = strtotime($demoDate.' 00:00:00 UTC') - $daysAgo * 24 * 60 * 60;
        $purchaseDate = gmdate('Y-m-d H:i:s', $purchaseTimestamp);

        return ['customer_id' => $customer->id, 'purchase_date' => $purchaseDate];
    }
}
