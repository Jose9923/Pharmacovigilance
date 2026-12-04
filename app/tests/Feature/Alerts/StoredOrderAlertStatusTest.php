<?php

namespace Tests\Feature\Alerts;

use App\Models\AlertStatus;
use App\Models\Medication;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\QueryException;

class StoredOrderAlertStatusTest extends AlertTestCase
{
    public function test_orders_reject_an_unknown_status(): void
    {
        $orderId = $this->createOrder();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('FOREIGN KEY constraint failed');

        Order::whereKey($orderId)->update(['alert_status_id' => 999]);
    }

    public function test_moving_and_deleting_a_delivery_updates_its_orders(): void
    {
        $this->signInAsAdministrator();
        $this->customer->update(['phone' => null]);
        $original = $this->createOrder();
        $destination = $this->createOrder();
        $alert = $this->postJson('/api/alerts', [
            'order_id' => $original,
            'medication_id' => $this->medication->id,
            'channel' => 'email',
            'sent_at' => now()->toDateTimeString(),
        ])->assertCreated()->json('data.id');
        $this->assertStatus($original, AlertStatus::SENT);

        $this->patchJson('/api/alerts/'.$alert, ['order_id' => $destination])->assertOk();
        $this->assertStatus($original, AlertStatus::PENDING);
        $this->assertStatus($destination, AlertStatus::SENT);

        $this->deleteJson('/api/alerts/'.$alert)->assertOk();
        $this->assertStatus($destination, AlertStatus::PENDING);
    }

    public function test_an_unnotified_item_keeps_only_its_current_order_pending(): void
    {
        $this->signInAsAdministrator();
        $this->customer->update(['phone' => null]);
        $original = $this->createOrder();
        $destination = $this->createOrder();
        $this->postJson('/api/alerts/send', [
            'lot' => self::LOT, 'order_ids' => [$original, $destination], 'body' => self::EMAIL_MESSAGE,
        ])->assertAccepted();
        $this->runEmailWorker();
        $this->assertStatus($original, AlertStatus::SENT);
        $this->assertStatus($destination, AlertStatus::SENT);

        $extra = Medication::create(['name' => 'Second product', 'lot_number' => 'LOT-B']);
        $this->patchJson('/api/orders/'.$original, ['items' => [['medication_id' => $extra->id]]])->assertOk();
        $this->assertStatus($original, AlertStatus::PENDING);

        $item = Order::findOrFail($original)->items()->where('medication_id', $extra->id)->sole();
        $this->patchJson('/api/order-items/'.$item->id, ['order_id' => $destination])->assertOk();
        $this->assertStatus($original, AlertStatus::SENT);
        $this->assertStatus($destination, AlertStatus::PENDING);

        $this->deleteJson('/api/order-items/'.$item->id)->assertOk();
        $this->assertStatus($destination, AlertStatus::SENT);
    }

    private function assertStatus(int $orderId, int $statusId): void
    {
        $this->assertDatabaseHas('orders', ['id' => $orderId, 'alert_status_id' => $statusId]);
    }

    private function signInAsAdministrator(): void
    {
        $admin = User::create(['username' => 'admin', 'role' => 'administrador', 'password' => 'test-password']);
        $this->actingAs($admin, 'api');
    }
}
