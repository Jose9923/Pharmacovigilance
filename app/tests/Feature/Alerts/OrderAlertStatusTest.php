<?php

namespace Tests\Feature\Alerts;

use App\Models\AlertStatus;
use App\Models\Medication;
use App\Models\Order;
use App\Models\User;
use App\Services\AlertService;
use Illuminate\Support\Facades\Http;

/**
 * Comprueba cómo se refleja el envío de cada canal en la bandeja y en el CSV de pedidos.
 */
class OrderAlertStatusTest extends AlertTestCase
{
    /**
     * Comprueba que un SMS fallido queda pendiente hasta que el proveedor acepta el reintento.
     */
    public function test_a_failed_sms_leaves_only_sms_pending_until_the_retry_succeeds(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::sequence()
                ->push(['message' => 'Rejected'], 400)
                ->push(['sid' => 'SM' . str_repeat('1', 32), 'status' => 'queued'], 201),
        ]);
        $orderId = $this->createOrder();
        $this->assertDatabaseHas('orders', ['id' => $orderId, 'alert_status_id' => AlertStatus::PENDING]);
        $purchase = ['lot' => self::LOT, 'order_ids' => [$orderId]];
        $this->getJson('/api/orders?alert_status=email_pending')->assertOk()
            ->assertJsonPath('data.0.id', $orderId)
            ->assertJsonPath('data.0.email_status', 'pending');

        $this->postJson('/api/alerts/send', $purchase + [
            'channels' => ['email', 'sms'],
            'body' => self::EMAIL_MESSAGE,
        ])->assertStatus(207);
        $this->assertDatabaseHas('orders', ['id' => $orderId, 'alert_status_id' => AlertStatus::PENDING]);
        $this->runEmailWorker();
        $this->assertDatabaseHas('orders', ['id' => $orderId, 'alert_status_id' => AlertStatus::SMS_PENDING]);

        $this->getJson('/api/orders?alert_status=sms_pending')->assertOk()
            ->assertJsonPath('data.0.id', $orderId)
            ->assertJsonPath('data.0.alert_status', 'sms_pending')
            ->assertJsonPath('data.0.email_status', 'sent')
            ->assertJsonPath('data.0.sms_status', 'pending');
        $this->getJson('/api/orders?alert_status=pending')->assertOk()->assertJsonPath('data.0.id', $orderId);
        $this->getJson('/api/orders?alert_status=email_pending')->assertOk()->assertJsonCount(0, 'data');

        $this->postJson('/api/alerts/send', $purchase + ['channels' => ['sms']])->assertOk();
        $this->assertDatabaseHas('orders', ['id' => $orderId, 'alert_status_id' => AlertStatus::SENT]);

        $this->getJson('/api/orders?alert_status=sent')->assertOk()
            ->assertJsonPath('data.0.id', $orderId)
            ->assertJsonPath('data.0.alert_status', 'sent')
            ->assertJsonPath('data.0.sms_status', 'sent');
        $this->getJson('/api/orders?alert_status=pending')->assertOk()->assertJsonCount(0, 'data');
    }

    /**
     * Comprueba que un SMS registrado deja pendiente el correo hasta que lo procesa la cola.
     */
    public function test_a_recorded_sms_leaves_only_email_pending_until_the_email_is_sent(): void
    {
        $orderId = $this->createOrder();
        $this->recordDelivery($orderId, $this->medication, 'sms');

        $this->assertDatabaseHas('orders', ['id' => $orderId, 'alert_status_id' => AlertStatus::EMAIL_PENDING]);
        $this->getJson('/api/orders?alert_status=pending')->assertOk()
            ->assertJsonPath('data.0.alert_status', 'email_pending')
            ->assertJsonPath('data.0.email_status', 'pending')
            ->assertJsonPath('data.0.sms_status', 'sent');
        $this->getJson('/api/orders?lot=' . self::LOT . '&alert_status=email_pending')->assertOk()
            ->assertJsonPath('data.0.alert_status', 'email_pending');
        $this->getJson('/api/orders?alert_status=sms_pending')->assertOk()->assertJsonCount(0, 'data');

        $this->postJson('/api/alerts/send', [
            'lot' => self::LOT,
            'order_ids' => [$orderId],
            'channels' => ['email'],
            'body' => self::EMAIL_MESSAGE,
        ])->assertAccepted();
        $this->assertDatabaseHas('orders', ['id' => $orderId, 'alert_status_id' => AlertStatus::EMAIL_PENDING]);
        $this->runEmailWorker();
        $this->assertDatabaseHas('orders', ['id' => $orderId, 'alert_status_id' => AlertStatus::SENT]);
    }

    /**
     * Comprueba que el estado refleja los envíos de cada medicamento de los lotes seleccionados.
     */
    public function test_the_status_covers_each_medication_in_the_selected_lots(): void
    {
        $sameLot = Medication::create(['name' => 'Second product', 'lot_number' => self::LOT]);
        $otherLot = Medication::create(['name' => 'Third product', 'lot_number' => '0007']);
        $orderId = $this->createOrder();
        Order::findOrFail($orderId)->medications()->attach([$sameLot->id, $otherLot->id, $otherLot->id]);
        $this->recordDelivery($orderId, $this->medication, 'email');
        $this->recordDelivery($orderId, $this->medication, 'sms');
        $this->recordDelivery($orderId, $sameLot, 'email');
        $this->recordDelivery($orderId, $otherLot, 'email');
        $this->recordDelivery($orderId, $otherLot, 'sms');

        $this->getJson('/api/orders?lot=0007&alert_status=sent')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $orderId)
            ->assertJsonPath('data.0.alert_status', 'sent');
        $this->getJson('/api/orders?lot=' . self::LOT . '&alert_status=sms_pending')->assertOk()
            ->assertJsonPath('data.0.id', $orderId)
            ->assertJsonPath('data.0.alert_status', 'sms_pending')
            ->assertJsonPath('data.0.email_status', 'sent')
            ->assertJsonPath('data.0.sms_status', 'pending');
        $this->getJson('/api/orders?lots[]=0007&lots[]=' . self::LOT . '&alert_status=pending')->assertOk()
            ->assertJsonPath('data.0.alert_status', 'sms_pending');
        $this->getJson('/api/orders?lots[]=0007&lots[]=' . self::LOT . '&alert_status=sent')->assertOk()
            ->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('orders', ['id' => $orderId, 'alert_status_id' => AlertStatus::SMS_PENDING]);
    }

    /**
     * Verifica que el filtro de estado se aplica antes de paginar o exportar compras sin teléfono.
     */
    public function test_email_only_orders_are_filtered_before_pagination_and_export(): void
    {
        $this->customer->update(['phone' => null]);
        $first = $this->createOrder(purchasedAt: '2024-04-01');
        $this->createOrder(purchasedAt: '2024-04-02');
        $last = $this->createOrder(purchasedAt: '2024-04-03');
        $this->recordDelivery($last, $this->medication, 'email');

        $this->getJson('/api/orders?alert_status=sent')->assertOk()
            ->assertJsonPath('data.0.id', $last)
            ->assertJsonPath('data.0.sms_status', 'unavailable');
        $this->getJson('/api/orders?alert_status=sms_pending')->assertOk()->assertJsonCount(0, 'data');
        $query = '?alert_status=pending&per_page=1&page=2';
        $this->getJson('/api/orders' . $query)->assertOk()
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('data.0.id', $first)
            ->assertJsonPath('data.0.alert_status', 'pending');
        $this->getJson('/api/orders?alert_status=email_pending')->assertOk()->assertJsonCount(2, 'data');

        $export = $this->get('/api/orders/export' . $query)->assertOk()->assertDownload('orders.csv');
        $csv = $export->streamedContent();
        $this->assertStringContainsString('2024-04-01', $csv);
        $this->assertStringContainsString('2024-04-02', $csv);
        $this->assertStringNotContainsString('2024-04-03', $csv);
    }

    /**
     * Comprueba que las cuentas cliente tienen restringidos los estados internos y sus filtros.
     */
    public function test_customer_accounts_cannot_read_or_filter_internal_delivery_statuses(): void
    {
        $orderId = $this->createOrder();
        $user = User::create([
            'customer_id' => $this->customer->id,
            'role' => 'cliente',
            'username' => 'customer',
            'password' => 'test-password',
        ]);
        $this->actingAs($user, 'api');

        $this->getJson('/api/orders')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonMissingPath('data.0.alert_status')
            ->assertJsonMissingPath('data.0.alert_status_id')
            ->assertJsonMissingPath('data.0.email_status')
            ->assertJsonMissingPath('data.0.sms_status');
        $this->getJson('/api/orders/' . $orderId)->assertOk()->assertJsonMissingPath('data.alert_status_id');
        $this->getJson('/api/orders?alert_status=pending')->assertForbidden();
        $this->getJson('/api/orders/export?alert_status=pending')->assertForbidden();
    }

    /**
     * Registra un envío del operador para una compra, un medicamento y un canal concretos.
     *
     * @param int $orderId Identificador del pedido cuya alerta se comprueba.
     * @param Medication $medication Medicamento utilizado en la compra de prueba.
     * @param string $channel Canal por el que se registra la alerta.
     *
     * @return void
     */
    private function recordDelivery(int $orderId, Medication $medication, string $channel): void
    {
        app(AlertService::class)->create($this->operator->id, [
            'order_id' => $orderId,
            'medication_id' => $medication->id,
            'channel' => $channel,
            'sent_at' => now(),
        ]);
    }
}
