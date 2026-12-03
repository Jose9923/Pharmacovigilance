<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Seeder;

class OrderSeeder extends Seeder
{
    private const DAYS_BEFORE_DEMO = [
        'ana@example.test' => 5,
        'luis@example.test' => 45,
        'marta@example.test' => 3,
    ];

    public function run(): void
    {
        foreach (array_keys(self::DAYS_BEFORE_DEMO) as $email) {
            Order::firstOrCreate(self::orderAttributes($email));
        }
    }

    public static function orderAttributes(string $customerEmail): array
    {
        $customer = Customer::where('email', $customerEmail)->firstOrFail();
        $demoUser = User::where('username', UserSeeder::OPERATOR_USERNAME)->firstOrFail();
        // La fecha de la primera carga permite encontrar el mismo pedido al repetir el seeder.
        $demoDate = $demoUser->created_at->format('Y-m-d');
        $daysAgo = self::DAYS_BEFORE_DEMO[$customerEmail];
        $purchaseTimestamp = strtotime($demoDate.' 00:00:00 UTC') - $daysAgo * 24 * 60 * 60;
        $purchaseDate = gmdate('Y-m-d H:i:s', $purchaseTimestamp);

        return ['customer_id' => $customer->id, 'purchase_date' => $purchaseDate];
    }
}
