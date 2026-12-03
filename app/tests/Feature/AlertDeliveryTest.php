<?php

namespace Tests\Feature;

use App\Mail\MessageMail;
use App\Models\Customer;
use App\Models\Medication;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AlertDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private const LOT = 'LOT-013';

    private const PHONE = '+12025550123';

    private Customer $customer;

    private Medication $medication;

    private User $operator;

    protected function beforeRefreshingDatabase(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'jwt.secret' => bin2hex(random_bytes(32)),
            'jwt.algo' => 'HS256',
            'cache.default' => 'array',
            'mail.default' => 'array',
            'mail.from.address' => 'farmacia@example.test',
            'services.twilio.sid' => 'AC'.str_repeat('0', 32),
            'services.twilio.token' => 'token-de-prueba',
            'services.twilio.from' => '+12025550124',
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->operator = User::query()->create([
            'username' => 'operador', 'password' => 'clave-de-prueba', 'role' => 'operador',
        ]);
        $this->actingAs($this->operator, 'api');
        $this->customer = Customer::query()->create([
            'name' => 'Cliente', 'email' => 'cliente@example.test', 'phone' => self::PHONE,
        ]);
        $this->medication = Medication::query()->create(['name' => 'Medicamento', 'lot_number' => self::LOT]);
    }

    public function test_default_email_and_later_sms_each_group_purchases_without_duplicate_deliveries(): void
    {
        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM'.str_repeat('1', 32), 'status' => 'queued'], 201)]);
        $orders = [$this->order(), $this->order()];

        $this->sendAlert($orders)->assertOk()->assertJsonPath('data.sent_customers', 1)
            ->assertJsonPath('data.deliveries.0.status', 'sent')->assertJsonPath('data.deliveries.0.channel', 'email');
        Http::assertNothingSent();
        $inbox = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $inbox);
        $email = $inbox->sole()->getOriginalMessage();
        $this->assertSame($this->customer->email, $email->getTo()[0]->getAddress());
        $this->assertSame('Medication safety alert', $email->getSubject());
        $this->assertStringContainsString('Your pharmacy has issued a safety alert for lot '.self::LOT, $email->getTextBody());

        $this->sendAlert($orders, ['sms'])->assertOk()->assertJsonPath('data.sent_customers', 1)
            ->assertJsonPath('data.deliveries.0.status', 'sent')->assertJsonPath('data.deliveries.0.channel', 'sms');
        Http::assertSent(function (Request $request) {
            return $request->method() === 'POST' && $request['To'] === self::PHONE
                && $request['From'] === config('services.twilio.from') && str_contains($request['Body'], self::LOT);
        });

        $repeat = $this->sendAlert($orders, ['email', 'sms'])->assertOk()
            ->assertJsonPath('data.sent_customers', 0)->assertJsonPath('data.skipped_customers', 1)
            ->assertJsonPath('data.failed_customers', 0);
        $this->assertEqualsCanonicalizing([
            ['customer_id' => $this->customer->id, 'channel' => 'email', 'status' => 'already_sent'],
            ['customer_id' => $this->customer->id, 'channel' => 'sms', 'status' => 'already_sent'],
        ], $repeat->json('data.deliveries'));
        $this->assertCount(1, $inbox);
        Http::assertSentCount(1);
        $this->assertDatabaseCount('alerts', 4);
        foreach ($orders as $order) {
            foreach (['email', 'sms'] as $channel) {
                $this->assertDatabaseHas('alerts', [
                    'order_id' => $order, 'medication_id' => $this->medication->id, 'customer_id' => $this->customer->id,
                    'user_id' => $this->operator->id, 'channel' => $channel,
                ]);
            }
        }
    }

    public function test_custom_email_subject_keeps_the_default_body(): void
    {
        $subject = 'Notice <2026> & details';
        $lot = 'LOT<&42>';
        $this->customer->update(['name' => 'Mary <Jones>']);
        $this->medication->update(['name' => 'Product <A> & B', 'lot_number' => $lot]);
        $this->postJson('/api/alerts/send', [
            'lot' => $lot, 'order_ids' => [$this->order()], 'subject' => $subject,
        ])->assertOk();

        $email = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame($subject, $email->getSubject());
        $this->assertStringContainsString('Your pharmacy has issued a safety alert for lot '.$lot, $email->getTextBody());
        foreach ([$this->customer->name, $this->medication->name, $lot] as $field) {
            $this->assertStringContainsString(e($field), $email->getHtmlBody());
            $this->assertStringNotContainsString($field, $email->getHtmlBody());
            $this->assertStringContainsString($field, $email->getTextBody());
        }
        $this->assertStringContainsString(e($subject), $email->getHtmlBody());
        $this->assertMatchesRegularExpression('/<li\b[^>]*>Product &lt;A&gt; &amp; B<\/li>/', $email->getHtmlBody());
        $this->assertMatchesRegularExpression('/class="email-guidance-content"[^>]*style="[^"]*border-left:/', $email->getHtmlBody());
        $this->assertStringNotContainsString('Message from your pharmacy', $email->getHtmlBody());
    }

    public function test_custom_multiline_body_is_plain_text_and_keeps_the_default_subject(): void
    {
        $body = "Consulte <indicaciones> & horarios.\nLlame a la farmacia.";
        $this->medication->update(['name' => 'Producto Alfa']);
        $secondMedication = Medication::query()->create(['name' => 'Producto Beta', 'lot_number' => self::LOT]);
        $orders = [$this->order(), $this->order(medication: $secondMedication)];
        $this->postJson('/api/alerts/send', [
            'lot' => self::LOT, 'order_ids' => $orders, 'body' => $body,
        ])->assertOk();

        $email = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame('Medication safety alert', $email->getSubject());
        $this->assertStringContainsString($body, $email->getTextBody());
        $this->assertStringContainsString('Message from your pharmacy', $email->getHtmlBody());
        $this->assertMatchesRegularExpression(
            '/Consulte &lt;indicaciones&gt; &amp; horarios\.<br\s*\/?>\s*Llame a la farmacia\./',
            $email->getHtmlBody(),
        );
        $this->assertStringNotContainsString('<indicaciones>', $email->getHtmlBody());
        foreach ([$email->getTextBody(), $email->getHtmlBody()] as $version) {
            $this->assertStringContainsString('Your pharmacy has issued a safety alert for lot', $version);
            $this->assertStringContainsString(self::LOT, $version);
            $this->assertStringContainsString('Producto Alfa', $version);
            $this->assertStringContainsString('Producto Beta', $version);
            $this->assertStringContainsString('Contact the pharmacy', $version);
        }
    }

    public function test_generic_mail_still_renders_arbitrary_subject_and_body(): void
    {
        $subject = 'Office <hours>';
        $body = "\nFirst & second\nFinal <line>\n";
        $message = new MessageMail($subject, $body);
        $preview = $message->render();
        $this->assertMatchesRegularExpression('/class="email-header"[^>]*style="[^"]*background-color:/', $preview);
        $this->assertStringNotContainsString('<link', $preview);
        Mail::to($this->customer->email)->send($message);

        $email = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame($preview, $email->getHtmlBody());
        $this->assertSame($subject, $email->getSubject());
        $this->assertSame($body, $email->getTextBody());
        $this->assertStringContainsString(e($subject), $email->getHtmlBody());
        $this->assertStringContainsString(nl2br(e($body), false), $email->getHtmlBody());
        $this->assertStringNotContainsString('Medications in this lot', $email->getHtmlBody());
    }

    #[DataProvider('purchaseRanges')]
    public function test_search_and_delivery_include_the_same_purchase_dates(array $filters, string $first, string $last): void
    {
        $firstDay = new DateTimeImmutable($first);
        $lastDay = new DateTimeImmutable($last);
        $startOrder = $this->order(purchasedAt: $firstDay->format('Y-m-d 00:00:00'));
        $endOrder = $this->order(purchasedAt: $lastDay->format('Y-m-d 23:59:59'));
        $otherCustomer = Customer::query()->create(['name' => 'Otra cliente', 'email' => 'otra@example.test', 'phone' => self::PHONE]);
        $outsideMedication = Medication::query()->create(['name' => 'Otro producto', 'lot_number' => self::LOT]);
        $excluded = [
            $this->order($otherCustomer, $firstDay->modify('-1 day')->format('Y-m-d 23:59:59'), $outsideMedication),
            $this->order($otherCustomer, $lastDay->modify('+1 day')->format('Y-m-d 00:00:00'), $outsideMedication),
        ];
        $filters['lot'] = self::LOT;
        $query = http_build_query($filters);
        $found = $this->getJson('/api/orders?'.$query)->assertOk()->json('data');
        $foundIds = array_column($found, 'id');
        $this->assertEqualsCanonicalizing([$startOrder, $endOrder], $foundIds);
        $this->getJson('/api/medications/search?'.$query)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->medication->id);

        Http::fake();
        foreach ($excluded as $outsideOrder) {
            $this->postJson('/api/alerts/send', $filters + [
                'order_ids' => [$startOrder, $outsideOrder], 'channels' => ['email', 'sms'],
            ])->assertUnprocessable()->assertJsonValidationErrors('order_ids');
        }
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
        Http::assertNothingSent();
        $this->assertDatabaseCount('alerts', 0);

        $this->postJson('/api/alerts/send', $filters + ['order_ids' => $foundIds])->assertOk()
            ->assertJsonPath('data.sent_customers', 1);
        $this->assertDatabaseCount('alerts', 2);
        foreach ($foundIds as $orderId) {
            $this->assertDatabaseHas('alerts', ['order_id' => $orderId, 'channel' => 'email']);
        }
    }

    public static function purchaseRanges(): array
    {
        return [
            'default thirty calendar days' => [[], 'today -29 days', 'today'],
            'historical inclusive range' => [['start_date' => '2024-02-28', 'end_date' => '2024-02-29'], '2024-02-28', '2024-02-29'],
            'thirty days ending on a supplied date' => [['end_date' => '2024-02-29'], '2024-01-31', '2024-02-29'],
            'supplied start through today' => [['start_date' => '2024-03-01'], '2024-03-01', 'today'],
        ];
    }

    #[DataProvider('invalidPurchaseRanges')]
    public function test_invalid_purchase_ranges_are_rejected_by_search_and_delivery(array $filters, string $error): void
    {
        $filters['lot'] = self::LOT;
        foreach (['/api/orders', '/api/medications/search'] as $path) {
            $this->getJson($path.'?'.http_build_query($filters))->assertUnprocessable()->assertJsonValidationErrors($error);
        }
        $this->postJson('/api/alerts/send', $filters + ['order_ids' => [$this->order()]])
            ->assertUnprocessable()->assertJsonValidationErrors($error);
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
        $this->assertDatabaseCount('alerts', 0);
    }

    public static function invalidPurchaseRanges(): array
    {
        return [
            'inverted range' => [['start_date' => '2024-03-01', 'end_date' => '2024-02-29'], 'end_date'],
            'invalid start' => [['start_date' => '2024-02-30'], 'start_date'],
            'invalid end' => [['end_date' => '29/02/2024'], 'end_date'],
        ];
    }

    #[DataProvider('subjectLineBreaks')]
    public function test_a_line_break_in_the_subject_prevents_delivery(string $lineBreak): void
    {
        $this->postJson('/api/alerts/send', [
            'lot' => self::LOT, 'order_ids' => [$this->order()], 'subject' => 'Aviso'.$lineBreak.'Segunda línea',
        ])->assertUnprocessable()->assertJsonValidationErrors('subject');

        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
        $this->assertDatabaseCount('alerts', 0);
    }

    public static function subjectLineBreaks(): array
    {
        return ['CR' => ["\r"], 'LF' => ["\n"], 'CRLF' => ["\r\n"]];
    }

    public function test_retry_after_partial_failure_only_sends_the_failed_channel(): void
    {
        Http::fake(['api.twilio.com/*' => Http::sequence()
            ->push(['message' => 'detalle-privado-del-proveedor'], 400)
            ->push(['sid' => 'SM'.str_repeat('1', 32), 'status' => 'queued'], 201)]);
        $order = $this->order();

        $partial = $this->sendAlert([$order], ['email', 'sms'])->assertStatus(207)->assertDontSee('detalle-privado-del-proveedor');
        $this->assertEqualsCanonicalizing([
            ['customer_id' => $this->customer->id, 'channel' => 'email', 'status' => 'sent'],
            ['customer_id' => $this->customer->id, 'channel' => 'sms', 'status' => 'failed'],
        ], $partial->json('data.deliveries'));
        $this->assertDatabaseCount('alerts', 1);
        $this->assertDatabaseHas('alerts', ['order_id' => $order, 'channel' => 'email']);

        $retry = $this->sendAlert([$order], ['email', 'sms'])->assertOk();
        $this->assertEqualsCanonicalizing([
            ['customer_id' => $this->customer->id, 'channel' => 'email', 'status' => 'already_sent'],
            ['customer_id' => $this->customer->id, 'channel' => 'sms', 'status' => 'sent'],
        ], $retry->json('data.deliveries'));
        $this->assertDatabaseCount('alerts', 2);
        $this->assertDatabaseHas('alerts', ['order_id' => $order, 'channel' => 'sms']);
        Http::assertSentCount(2);
        $this->assertCount(1, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_sms_refused_by_the_provider_returns_a_safe_error_without_audit(): void
    {
        Http::fake(['api.twilio.com/*' => Http::response(['message' => 'detalle-privado-del-proveedor'], 400)]);

        $this->sendAlert([$this->order()], ['sms'])->assertStatus(502)->assertJsonPath('success', false)
            ->assertJsonPath('errors.deliveries.0.status', 'failed')->assertDontSee('detalle-privado-del-proveedor');

        Http::assertSentCount(1);
        $this->assertDatabaseCount('alerts', 0);
    }

    public function test_a_rejected_email_does_not_prevent_sms_delivery(): void
    {
        Event::listen(MessageSending::class, static function (): bool {
            return false;
        });
        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM'.str_repeat('1', 32), 'status' => 'queued'], 201)]);
        $order = $this->order();

        $response = $this->sendAlert([$order], ['email', 'sms'])->assertStatus(207);
        $this->assertEqualsCanonicalizing([
            ['customer_id' => $this->customer->id, 'channel' => 'email', 'status' => 'failed'],
            ['customer_id' => $this->customer->id, 'channel' => 'sms', 'status' => 'sent'],
        ], $response->json('data.deliveries'));
        $this->assertDatabaseCount('alerts', 1);
        $this->assertDatabaseHas('alerts', ['order_id' => $order, 'channel' => 'sms']);
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
        Http::assertSentCount(1);
    }

    public function test_one_customer_without_a_phone_does_not_block_other_customers(): void
    {
        $second = Customer::query()->create(['name' => 'Otra cliente', 'email' => 'otra@example.test']);
        $firstOrder = $this->order();
        $secondOrder = $this->order($second);
        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM'.str_repeat('1', 32), 'status' => 'queued'], 201)]);

        $response = $this->sendAlert([$secondOrder, $firstOrder], ['sms'])->assertStatus(207)
            ->assertJsonPath('data.sent_customers', 1)->assertJsonPath('data.failed_customers', 1)
            ->assertJsonPath('data.skipped_customers', 0);
        $this->assertEqualsCanonicalizing([
            ['customer_id' => $this->customer->id, 'channel' => 'sms', 'status' => 'sent'],
            ['customer_id' => $second->id, 'channel' => 'sms', 'status' => 'invalid_phone'],
        ], $response->json('data.deliveries'));
        $this->assertDatabaseCount('alerts', 1);
        $this->assertDatabaseHas('alerts', ['customer_id' => $this->customer->id, 'order_id' => $firstOrder, 'channel' => 'sms']);
        Http::assertSentCount(1);
    }

    public function test_sms_without_configuration_is_rejected_before_contacting_the_provider(): void
    {
        config(['services.twilio.token' => null]);

        $this->sendAlert([$this->order()], ['sms'])->assertStatus(503)
            ->assertJsonPath('errors.deliveries.0.status', 'not_configured');

        Http::assertNothingSent();
        $this->assertDatabaseCount('alerts', 0);
    }

    public function test_sms_without_a_valid_phone_is_rejected_before_contacting_the_provider(): void
    {
        $this->customer->update(['phone' => null]);

        $this->sendAlert([$this->order()], ['sms'])->assertUnprocessable()
            ->assertJsonPath('errors.deliveries.0.status', 'invalid_phone');

        Http::assertNothingSent();
        $this->assertDatabaseCount('alerts', 0);
    }

    #[DataProvider('invalidChannels')]
    public function test_invalid_channels_reject_the_whole_request(mixed $channels): void
    {
        $this->postJson('/api/alerts/send', [
            'lot' => self::LOT, 'order_ids' => [$this->order()], 'channels' => $channels,
        ])->assertUnprocessable()->assertJsonPath('success', false);

        Http::assertNothingSent();
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
        $this->assertDatabaseCount('alerts', 0);
    }

    public static function invalidChannels(): array
    {
        return ['empty' => [[]], 'string' => ['email'], 'unknown' => [['email', 'fax']], 'duplicate' => [['sms', 'sms']]];
    }

    private function order(?Customer $customer = null, ?string $purchasedAt = null, ?Medication $medication = null): int
    {
        $order = ($customer ?? $this->customer)->orders()->create(['purchase_date' => $purchasedAt ?? date('Y-m-d')]);
        $order->items()->create(['medication_id' => ($medication ?? $this->medication)->id]);

        return $order->id;
    }

    private function sendAlert(array $orders, ?array $channels = null): TestResponse
    {
        $payload = ['lot' => self::LOT, 'order_ids' => $orders];
        if ($channels !== null) {
            $payload['channels'] = $channels;
        }

        return $this->postJson('/api/alerts/send', $payload);
    }
}
