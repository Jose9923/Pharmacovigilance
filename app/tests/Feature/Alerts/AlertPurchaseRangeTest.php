<?php

namespace Tests\Feature\Alerts;

use App\Jobs\SendAlertEmail;
use App\Models\Customer;
use App\Models\Medication;
use DateTimeImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Compara el intervalo de fechas de la búsqueda por lote con el del envío de alertas.
 */
class AlertPurchaseRangeTest extends AlertTestCase
{
    /**
     * Verifica que la cola conserva las fechas calculadas al solicitar la alerta.
     */
    public function test_the_job_keeps_the_default_date_range_resolved_when_the_request_was_made(): void
    {
        Queue::fake();
        $today = new DateTimeImmutable('today');
        $orderId = $this->createOrder(purchasedAt: $today->format('Y-m-d'));
        $this->postJson('/api/alerts/send', [
            'lot' => self::LOT,
            'order_ids' => [$orderId],
            'body' => self::EMAIL_MESSAGE,
        ])->assertAccepted();

        $job = Queue::pushed(SendAlertEmail::class)->sole();
        $this->assertSame($today->modify('-29 days')->format('Y-m-d H:i:s'), $job->range->start);
        $this->assertSame($today->modify('+1 day')->format('Y-m-d H:i:s'), $job->range->endExclusive);
    }

    /**
     * Comprueba que la búsqueda y el envío incluyen las compras de los mismos días.
     *
     * @param array<string, string> $filters Filtros incluidos en la petición.
     * @param string $first Primer día que debe incluirse en el intervalo.
     * @param string $last Último día que debe incluirse en el intervalo.
     *
     * @return void
     */
    #[DataProvider('purchaseRanges')]
    public function test_search_and_delivery_include_the_same_purchase_dates(
        array $filters,
        string $first,
        string $last
    ): void {
        $firstDay = new DateTimeImmutable($first);
        $lastDay = new DateTimeImmutable($last);
        $startOrderId = $this->createOrder(purchasedAt: $firstDay->format('Y-m-d 00:00:00'));
        $endOrderId = $this->createOrder(purchasedAt: $lastDay->format('Y-m-d 23:59:59'));

        $otherCustomer = Customer::query()->create([
            'name' => 'Otra cliente',
            'email' => 'otra@example.test',
            'phone' => self::PHONE,
        ]);
        $outsideMedication = Medication::query()->create(['name' => 'Otro producto', 'lot_number' => self::LOT]);
        $beforeRange = $firstDay->modify('-1 day')->format('Y-m-d 23:59:59');
        $afterRange = $lastDay->modify('+1 day')->format('Y-m-d 00:00:00');
        $excludedOrderIds = [
            $this->createOrder($otherCustomer, $beforeRange, $outsideMedication),
            $this->createOrder($otherCustomer, $afterRange, $outsideMedication),
        ];
        $filters['lot'] = self::LOT;
        $query = http_build_query($filters);

        $orders = $this->getJson('/api/orders?' . $query);
        $medications = $this->getJson('/api/medications/search?' . $query);

        $orders->assertOk();
        $foundOrderIds = array_column($orders->json('data'), 'id');
        $this->assertEqualsCanonicalizing([$startOrderId, $endOrderId], $foundOrderIds);
        $medications->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->medication->id);

        Http::fake();
        foreach ($excludedOrderIds as $outsideOrderId) {
            $outsideRange = $this->postJson('/api/alerts/send', $filters + [
                'order_ids' => [$startOrderId, $outsideOrderId],
                'channels' => ['email', 'sms'],
                'body' => self::EMAIL_MESSAGE,
            ]);

            $outsideRange->assertUnprocessable()
                ->assertJsonValidationErrors('order_ids');
        }
        $this->assertCount(0, $this->sentEmails());
        Http::assertNothingSent();
        $this->assertDatabaseCount('alerts', 0);

        $withinRange = $this->postJson('/api/alerts/send', $filters + [
            'order_ids' => $foundOrderIds,
            'body' => self::EMAIL_MESSAGE,
        ]);

        $withinRange->assertAccepted()
            ->assertJsonPath('data.queued_customers', 1);
        $this->runEmailWorker();
        $this->assertDatabaseCount('alerts', 2);
        foreach ($foundOrderIds as $orderId) {
            $this->assertDatabaseHas('alerts', ['order_id' => $orderId, 'channel' => 'email']);
        }
    }

    /**
     * Proporciona las fechas de inicio y fin esperadas para cada combinación de filtros.
     *
     * @return array<string, array{array<string, string>, string, string}> Filtros y días extremos esperados.
     */
    public static function purchaseRanges(): array
    {
        return [
            'default thirty calendar days' => [[], 'today -29 days', 'today'],
            'historical inclusive range' => [
                ['start_date' => '2024-02-28', 'end_date' => '2024-02-29'],
                '2024-02-28',
                '2024-02-29',
            ],
            'thirty days ending on a supplied date' => [
                ['end_date' => '2024-02-29'],
                '2024-01-31',
                '2024-02-29',
            ],
            'supplied start through today' => [
                ['start_date' => '2024-03-01'],
                '2024-03-01',
                'today',
            ],
        ];
    }

    /**
     * Verifica que la búsqueda y el envío rechazan los mismos intervalos de compra inválidos.
     *
     * @param array<string, string> $filters Filtros incluidos en la petición.
     * @param string $error Campo que debe figurar entre los errores de validación.
     *
     * @return void
     */
    #[DataProvider('invalidPurchaseRanges')]
    public function test_invalid_purchase_ranges_are_rejected_by_search_and_delivery(
        array $filters,
        string $error
    ): void {
        $filters['lot'] = self::LOT;
        $query = http_build_query($filters);

        foreach (['/api/orders', '/api/medications/search'] as $path) {
            $search = $this->getJson($path . '?' . $query);

            $search->assertUnprocessable()
                ->assertJsonValidationErrors($error);
        }

        $orderId = $this->createOrder();
        $delivery = $this->postJson('/api/alerts/send', $filters + [
            'order_ids' => [$orderId],
            'body' => self::EMAIL_MESSAGE,
        ]);

        $delivery->assertUnprocessable()
            ->assertJsonValidationErrors($error);
        $this->assertCount(0, $this->sentEmails());
        $this->assertDatabaseCount('alerts', 0);
    }

    /**
     * Proporciona fechas inexistentes, formatos inválidos e intervalos invertidos.
     *
     * @return array<string, array{array<string, string>, string}> Filtros y campo rechazado.
     */
    public static function invalidPurchaseRanges(): array
    {
        return [
            'inverted range' => [['start_date' => '2024-03-01', 'end_date' => '2024-02-29'], 'end_date'],
            'invalid start' => [['start_date' => '2024-02-30'], 'start_date'],
            'invalid end' => [['end_date' => '29/02/2024'], 'end_date'],
        ];
    }
}
