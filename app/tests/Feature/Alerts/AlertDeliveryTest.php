<?php

namespace Tests\Feature\Alerts;

use App\Models\Customer;
use App\Models\Order;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Comprueba la agrupación, los reintentos y el historial de las alertas por correo y SMS.
 */
class AlertDeliveryTest extends AlertTestCase
{
    /**
     * Comprueba que el correo predeterminado y el SMS posterior agrupan las compras sin repetir los envíos.
     */
    public function test_default_email_and_later_sms_each_group_purchases_without_duplicate_deliveries(): void
    {
        $this->fakeAcceptedSms();
        $orderIds = [$this->createOrder(), $this->createOrder()];

        $emailDelivery = $this->sendAlert($orderIds);

        $emailDelivery->assertAccepted()
            ->assertJsonPath('data.sent_customers', 0)
            ->assertJsonPath('data.queued_customers', 1)
            ->assertJsonPath('data.deliveries.0.status', 'queued')
            ->assertJsonPath('data.deliveries.0.channel', 'email');
        $this->sendAlert(array_reverse($orderIds))->assertAccepted();
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseHas('jobs', ['queue' => 'email-alerts']);
        $this->assertDatabaseCount('alerts', 0);
        $this->assertCount(0, $this->sentEmails());
        Http::assertNothingSent();

        $this->runEmailWorker();
        $inbox = $this->sentEmails();
        $this->assertCount(1, $inbox);
        $email = $inbox->sole()->getOriginalMessage();
        $this->assertSame($this->customer->email, $email->getTo()[0]->getAddress());
        $this->assertSame('Medication safety alert', $email->getSubject());
        $this->assertStringContainsString(
            'Your pharmacy has issued a safety alert for lot ' . self::LOT,
            $email->getTextBody()
        );

        $smsDelivery = $this->sendAlert($orderIds, ['sms']);

        $smsDelivery->assertOk()
            ->assertJsonPath('data.sent_customers', 1)
            ->assertJsonPath('data.deliveries.0.status', 'sent')
            ->assertJsonPath('data.deliveries.0.channel', 'sms');
        $expectedBody = 'Your pharmacy has issued a safety alert for lot ' . self::LOT . ' in your purchase. '
            . 'Contact your pharmacy for guidance.';
        Http::assertSent(function (Request $request) use ($expectedBody) {
            return $request->method() === 'POST'
                && $request['To'] === self::PHONE
                && $request['From'] === config('services.twilio.from')
                && $request['Body'] === $expectedBody;
        });

        $repeat = $this->sendAlert($orderIds, ['email', 'sms']);

        $repeat->assertOk()
            ->assertJsonPath('data.sent_customers', 0)
            ->assertJsonPath('data.skipped_customers', 1)
            ->assertJsonPath('data.failed_customers', 0);
        $this->assertEqualsCanonicalizing([
            ['customer_id' => $this->customer->id, 'channel' => 'email', 'status' => 'already_sent'],
            ['customer_id' => $this->customer->id, 'channel' => 'sms', 'status' => 'already_sent'],
        ], $repeat->json('data.deliveries'));
        $this->assertCount(1, $inbox);
        Http::assertSentCount(1);

        $this->assertDatabaseCount('alerts', 4);
        foreach ($orderIds as $orderId) {
            foreach (['email', 'sms'] as $channel) {
                $this->assertDatabaseHas('alerts', [
                    'order_id' => $orderId,
                    'medication_id' => $this->medication->id,
                    'customer_id' => $this->customer->id,
                    'user_id' => $this->operator->id,
                    'channel' => $channel,
                ]);
            }
        }
    }

    /**
     * Comprueba que varias compras del mismo lote generan un correo y un SMS por cliente.
     */
    public function test_bulk_alert_sends_one_email_and_one_sms_per_customer_across_multiple_orders(): void
    {
        $this->fakeAcceptedSms();
        $otherCustomer = Customer::query()->create([
            'name' => 'Second customer',
            'email' => 'second@example.test',
            'phone' => '+12025550125',
        ]);
        $orderIds = [
            $this->createOrder($this->customer),
            $this->createOrder($otherCustomer),
            $this->createOrder($this->customer),
        ];
        $channels = ['email', 'sms'];

        $first = $this->sendAlert($orderIds, $channels);

        $first->assertAccepted()
            ->assertJsonPath('data.sent_customers', 2)
            ->assertJsonPath('data.queued_customers', 2)
            ->assertJsonPath('data.skipped_customers', 0)
            ->assertJsonPath('data.failed_customers', 0);
        $this->assertDatabaseCount('jobs', 2);
        $this->assertDatabaseCount('alerts', 3);
        $this->assertCount(0, $this->sentEmails());
        Http::assertSentCount(2);
        $this->runEmailWorker();
        $recipients = [];
        foreach ($this->sentEmails() as $message) {
            $to = $message->getOriginalMessage()->getTo();
            $this->assertCount(1, $to);
            $recipients[] = $to[0]->getAddress();
        }
        $this->assertEqualsCanonicalizing([$this->customer->email, $otherCustomer->email], $recipients);
        Http::assertSentCount(2);
        foreach ([$this->customer, $otherCustomer] as $customer) {
            Http::assertSent(fn (Request $request) => $request['To'] === $customer->phone);
        }
        $this->assertDatabaseCount('alerts', 6);
        foreach ($orderIds as $orderId) {
            foreach ($channels as $channel) {
                $this->assertDatabaseHas('alerts', ['order_id' => $orderId, 'channel' => $channel]);
            }
        }

        $repeat = $this->sendAlert($orderIds, $channels);

        $repeat->assertOk()
            ->assertJsonPath('data.sent_customers', 0)
            ->assertJsonPath('data.skipped_customers', 2)
            ->assertJsonPath('data.failed_customers', 0);
        foreach (
            [
            [$first, 'queued', 'sent'],
            [$repeat, 'already_sent', 'already_sent'],
            ] as [$response, $emailStatus, $smsStatus]
        ) {
            $this->assertEqualsCanonicalizing([
                ['customer_id' => $this->customer->id, 'channel' => 'email', 'status' => $emailStatus],
                ['customer_id' => $this->customer->id, 'channel' => 'sms', 'status' => $smsStatus],
                ['customer_id' => $otherCustomer->id, 'channel' => 'email', 'status' => $emailStatus],
                ['customer_id' => $otherCustomer->id, 'channel' => 'sms', 'status' => $smsStatus],
            ], $response->json('data.deliveries'));
        }
        $this->assertCount(2, $this->sentEmails());
        Http::assertSentCount(2);
        $this->assertDatabaseCount('alerts', 6);
    }

    /**
     * Verifica que el SMS de prueba usa el nombre literal de la plantilla al llamar a Twilio.
     */
    public function test_trial_sms_posts_the_literal_template_name_to_the_messages_endpoint(): void
    {
        config(['services.twilio.trial_mode' => true]);
        $this->fakeAcceptedSms();
        $orderId = $this->createOrder();

        $response = $this->sendAlert([$orderId], ['sms']);

        $response->assertOk()
            ->assertJsonPath('data.deliveries.0.status', 'sent');
        Http::assertSentCount(1);
        [$request] = Http::recorded()->sole();
        $expectedUrl = 'https://api.twilio.com/2010-04-01/Accounts/' . config('services.twilio.sid') . '/Messages.json';
        $this->assertSame($expectedUrl, $request->url());
        $this->assertSame('POST', $request->method());
        $this->assertTrue($request->isForm());
        $this->assertSame(self::PHONE, $request['To']);
        $this->assertSame(config('services.twilio.from'), $request['From']);
        $this->assertSame('sms_customer_support', $request['Body']);
        $this->assertArrayNotHasKey('ContentSid', $request->data());
        $this->assertDatabaseHas('alerts', ['order_id' => $orderId, 'channel' => 'sms']);
    }

    /**
     * Comprueba que al reintentar un resultado parcial solo vuelve a enviarse el canal fallido.
     */
    public function test_retry_after_partial_failure_only_sends_the_failed_channel(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::sequence()
                ->push(['message' => 'detalle-privado-del-proveedor'], 400)
                ->push(['sid' => 'SM' . str_repeat('1', 32), 'status' => 'queued'], 201),
        ]);
        $orderId = $this->createOrder();

        $firstAttempt = $this->sendAlert([$orderId], ['email', 'sms']);

        $firstAttempt->assertStatus(207)
            ->assertDontSee('detalle-privado-del-proveedor');
        $this->assertEqualsCanonicalizing([
            ['customer_id' => $this->customer->id, 'channel' => 'email', 'status' => 'queued'],
            ['customer_id' => $this->customer->id, 'channel' => 'sms', 'status' => 'failed'],
        ], $firstAttempt->json('data.deliveries'));
        $this->runEmailWorker();
        $this->assertDatabaseCount('alerts', 1);
        $this->assertDatabaseHas('alerts', ['order_id' => $orderId, 'channel' => 'email']);

        $retry = $this->sendAlert([$orderId], ['email', 'sms']);

        $retry->assertOk();
        $this->assertEqualsCanonicalizing([
            ['customer_id' => $this->customer->id, 'channel' => 'email', 'status' => 'already_sent'],
            ['customer_id' => $this->customer->id, 'channel' => 'sms', 'status' => 'sent'],
        ], $retry->json('data.deliveries'));
        $this->assertDatabaseCount('alerts', 2);
        $this->assertDatabaseHas('alerts', ['order_id' => $orderId, 'channel' => 'sms']);
        Http::assertSentCount(2);
        $this->assertCount(1, $this->sentEmails());
    }

    /**
     * Comprueba que un rechazo de Twilio devuelve un error y no deja un envío en el historial.
     */
    public function test_sms_refused_by_the_provider_returns_a_safe_error_without_audit(): void
    {
        Http::fake(['api.twilio.com/*' => Http::response(['message' => 'detalle-privado-del-proveedor'], 400)]);
        $orderId = $this->createOrder();

        $response = $this->sendAlert([$orderId], ['sms']);

        $response->assertStatus(502)
            ->assertJsonPath('success', false)
            ->assertJsonPath('errors.deliveries.0.status', 'failed')
            ->assertDontSee('detalle-privado-del-proveedor');
        Http::assertSentCount(1);
        $this->assertDatabaseCount('alerts', 0);
    }

    /**
     * Verifica que la cola reintenta el correo rechazado sin repetir el SMS ya aceptado.
     */
    public function test_the_worker_retries_a_rejected_email_without_repeating_the_sms(): void
    {
        $mailAccepted = false;
        Event::listen(MessageSending::class, static function () use (&$mailAccepted): bool {
            return $mailAccepted;
        });
        $this->fakeAcceptedSms();
        $orderId = $this->createOrder();

        $response = $this->sendAlert([$orderId], ['email', 'sms']);

        $response->assertAccepted();
        $this->assertEqualsCanonicalizing([
            ['customer_id' => $this->customer->id, 'channel' => 'email', 'status' => 'queued'],
            ['customer_id' => $this->customer->id, 'channel' => 'sms', 'status' => 'sent'],
        ], $response->json('data.deliveries'));
        $this->runEmailWorker();
        $this->assertDatabaseHas('jobs', ['queue' => 'email-alerts', 'attempts' => 1]);
        $this->assertDatabaseCount('alerts', 1);
        $this->assertDatabaseHas('alerts', ['order_id' => $orderId, 'channel' => 'sms']);
        $this->assertCount(0, $this->sentEmails());
        $mailAccepted = true;
        $this->travel(61)->seconds();
        $this->runEmailWorker();
        $this->assertCount(1, $this->sentEmails());
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('alerts', 2);
        $this->assertDatabaseCount('failed_jobs', 0);
        Http::assertSentCount(1);
    }

    /**
     * Comprueba que dos selecciones con compras en común no vuelven a notificar las ya completadas.
     */
    public function test_overlapping_selections_do_not_send_a_second_email_for_completed_purchases(): void
    {
        $first = $this->createOrder();
        $second = $this->createOrder();
        $this->sendAlert([$first, $second])->assertAccepted();
        $this->sendAlert([$second])->assertAccepted();

        $this->runEmailWorker();

        $this->assertCount(1, $this->sentEmails());
        $this->assertDatabaseCount('alerts', 2);
        $this->assertDatabaseCount('jobs', 0);
    }

    /**
     * Comprueba que reasignar la compra antes de ejecutar la cola impide el envío al cliente anterior.
     */
    public function test_reassigning_an_order_before_the_worker_runs_prevents_delivery(): void
    {
        $orderId = $this->createOrder();
        $this->sendAlert([$orderId])->assertAccepted();
        $newCustomer = Customer::create(['name' => 'Another customer', 'email' => 'another@example.test']);
        Order::whereKey($orderId)->update(['customer_id' => $newCustomer->id]);

        $this->runEmailWorker();

        $this->assertCount(0, $this->sentEmails());
        $this->assertDatabaseCount('alerts', 0);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseHas('failed_jobs', ['queue' => 'email-alerts']);
    }

    /**
     * Verifica que un cliente sin teléfono no impide procesar las alertas de los demás clientes.
     */
    public function test_one_customer_without_a_phone_does_not_block_other_customers(): void
    {
        $customerWithoutPhone = Customer::query()->create([
            'name' => 'Otra cliente',
            'email' => 'otra@example.test',
        ]);
        $orderWithPhone = $this->createOrder();
        $orderWithoutPhone = $this->createOrder($customerWithoutPhone);
        $this->fakeAcceptedSms();

        $response = $this->sendAlert([$orderWithoutPhone, $orderWithPhone], ['sms']);

        $response->assertStatus(207)
            ->assertJsonPath('data.sent_customers', 1)
            ->assertJsonPath('data.failed_customers', 1)
            ->assertJsonPath('data.skipped_customers', 0);
        $this->assertEqualsCanonicalizing([
            ['customer_id' => $this->customer->id, 'channel' => 'sms', 'status' => 'sent'],
            ['customer_id' => $customerWithoutPhone->id, 'channel' => 'sms', 'status' => 'invalid_phone'],
        ], $response->json('data.deliveries'));
        $this->assertDatabaseCount('alerts', 1);
        $this->assertDatabaseHas('alerts', [
            'customer_id' => $this->customer->id,
            'order_id' => $orderWithPhone,
            'channel' => 'sms',
        ]);
        Http::assertSentCount(1);
    }

    /**
     * Verifica que la aplicación detecta la configuración incompleta antes de contactar con Twilio.
     *
     * @param string $setting Clave de la configuración de Twilio que se deja vacía.
     *
     * @return void
     */
    #[DataProvider('missingProductionSmsSettings')]
    public function test_sms_without_configuration_is_rejected_before_contacting_the_provider(string $setting): void
    {
        config([$setting => null]);
        $orderId = $this->createOrder();

        $response = $this->sendAlert([$orderId], ['sms']);

        $response->assertStatus(503)
            ->assertJsonPath('errors.deliveries.0.status', 'not_configured');
        Http::assertNothingSent();
        $this->assertDatabaseCount('alerts', 0);
    }

    /**
     * Enumera las claves de configuración que Twilio necesita para enviar un SMS.
     *
     * @return array<string, array{string}> Clave de configuración que se desactiva en cada caso.
     */
    public static function missingProductionSmsSettings(): array
    {
        return [
            'account SID' => ['services.twilio.sid'],
            'auth token' => ['services.twilio.token'],
            'sender' => ['services.twilio.from'],
        ];
    }

    /**
     * Comprueba que un teléfono inválido impide que la petición llegue al proveedor.
     */
    public function test_sms_without_a_valid_phone_is_rejected_before_contacting_the_provider(): void
    {
        $this->customer->update(['phone' => null]);
        $orderId = $this->createOrder();

        $response = $this->sendAlert([$orderId], ['sms']);

        $response->assertUnprocessable()
            ->assertJsonPath('errors.deliveries.0.status', 'invalid_phone');
        Http::assertNothingSent();
        $this->assertDatabaseCount('alerts', 0);
    }

    /**
     * Verifica que una selección de canales inválida impide procesar la petición completa.
     *
     * @param mixed $channels Canales incluidos en la petición de prueba.
     *
     * @return void
     */
    #[DataProvider('invalidChannels')]
    public function test_invalid_channels_reject_the_whole_request(mixed $channels): void
    {
        $orderId = $this->createOrder();

        $response = $this->postJson('/api/alerts/send', [
            'lot' => self::LOT,
            'order_ids' => [$orderId],
            'channels' => $channels,
            'body' => self::EMAIL_MESSAGE,
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('success', false);
        Http::assertNothingSent();
        $this->assertCount(0, $this->sentEmails());
        $this->assertDatabaseCount('alerts', 0);
    }

    /**
     * Proporciona selecciones con canales vacíos, desconocidos, duplicados o con un formato incorrecto.
     *
     * @return array<string, array{list<string>|string}> Valor inválido del campo de canales por escenario.
     */
    public static function invalidChannels(): array
    {
        return [
            'empty' => [[]],
            'string' => ['email'],
            'unknown' => [['fax']],
            'duplicate' => [['sms', 'sms']],
        ];
    }

    /**
     * Solicita una alerta para las compras indicadas e incluye el mensaje cuando se pide correo.
     *
     * @param list<int> $orderIds Identificadores de las compras seleccionadas.
     * @param list<string>|null $channels Canales solicitados, o null para usar el predeterminado.
     *
     * @return TestResponse Respuesta de la API al solicitar los envíos.
     */
    private function sendAlert(array $orderIds, ?array $channels = null): TestResponse
    {
        $payload = ['lot' => self::LOT, 'order_ids' => $orderIds];
        if ($channels === null || in_array('email', $channels, true)) {
            $payload['body'] = self::EMAIL_MESSAGE;
        }
        if ($channels !== null) {
            $payload['channels'] = $channels;
        }

        return $this->postJson('/api/alerts/send', $payload);
    }

    /**
     * Simula la respuesta de Twilio al aceptar un SMS en su cola.
     */
    private function fakeAcceptedSms(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'SM' . str_repeat('1', 32),
                'status' => 'queued',
            ], 201),
        ]);
    }
}
