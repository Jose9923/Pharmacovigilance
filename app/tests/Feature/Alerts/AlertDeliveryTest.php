<?php

namespace Tests\Feature\Alerts;

use App\Models\Customer;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

class AlertDeliveryTest extends AlertTestCase
{
    public function test_default_email_and_later_sms_each_group_purchases_without_duplicate_deliveries(): void
    {
        $this->fakeAcceptedSms();
        $orderIds = [$this->createOrder(), $this->createOrder()];

        $emailDelivery = $this->sendAlert($orderIds);

        $emailDelivery->assertOk()
            ->assertJsonPath('data.sent_customers', 1)
            ->assertJsonPath('data.deliveries.0.status', 'sent')
            ->assertJsonPath('data.deliveries.0.channel', 'email');
        Http::assertNothingSent();
        $inbox = $this->sentEmails();
        $this->assertCount(1, $inbox);
        $email = $inbox->sole()->getOriginalMessage();
        $this->assertSame($this->customer->email, $email->getTo()[0]->getAddress());
        $this->assertSame('Medication safety alert', $email->getSubject());
        $this->assertStringContainsString('Your pharmacy has issued a safety alert for lot '.self::LOT, $email->getTextBody());

        $smsDelivery = $this->sendAlert($orderIds, ['sms']);

        $smsDelivery->assertOk()
            ->assertJsonPath('data.sent_customers', 1)
            ->assertJsonPath('data.deliveries.0.status', 'sent')
            ->assertJsonPath('data.deliveries.0.channel', 'sms');
        $expectedBody = 'Your pharmacy has issued a safety alert for lot '.self::LOT.' in your purchase. '
            .'Contact your pharmacy for guidance.';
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

        $first->assertOk()
            ->assertJsonPath('data.sent_customers', 2)
            ->assertJsonPath('data.skipped_customers', 0)
            ->assertJsonPath('data.failed_customers', 0);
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
        foreach ([[$first, 'sent'], [$repeat, 'already_sent']] as [$response, $status]) {
            $this->assertEqualsCanonicalizing([
                ['customer_id' => $this->customer->id, 'channel' => 'email', 'status' => $status],
                ['customer_id' => $this->customer->id, 'channel' => 'sms', 'status' => $status],
                ['customer_id' => $otherCustomer->id, 'channel' => 'email', 'status' => $status],
                ['customer_id' => $otherCustomer->id, 'channel' => 'sms', 'status' => $status],
            ], $response->json('data.deliveries'));
        }
        $this->assertCount(2, $this->sentEmails());
        Http::assertSentCount(2);
        $this->assertDatabaseCount('alerts', 6);
    }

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
        $expectedUrl = 'https://api.twilio.com/2010-04-01/Accounts/'.config('services.twilio.sid').'/Messages.json';
        $this->assertSame($expectedUrl, $request->url());
        $this->assertSame('POST', $request->method());
        $this->assertTrue($request->isForm());
        $this->assertSame(self::PHONE, $request['To']);
        $this->assertSame(config('services.twilio.from'), $request['From']);
        $this->assertSame('sms_customer_support', $request['Body']);
        $this->assertArrayNotHasKey('ContentSid', $request->data());
        $this->assertDatabaseHas('alerts', ['order_id' => $orderId, 'channel' => 'sms']);
    }

    public function test_retry_after_partial_failure_only_sends_the_failed_channel(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::sequence()
                ->push(['message' => 'detalle-privado-del-proveedor'], 400)
                ->push(['sid' => 'SM'.str_repeat('1', 32), 'status' => 'queued'], 201),
        ]);
        $orderId = $this->createOrder();

        $firstAttempt = $this->sendAlert([$orderId], ['email', 'sms']);

        $firstAttempt->assertStatus(207)
            ->assertDontSee('detalle-privado-del-proveedor');
        $this->assertEqualsCanonicalizing([
            ['customer_id' => $this->customer->id, 'channel' => 'email', 'status' => 'sent'],
            ['customer_id' => $this->customer->id, 'channel' => 'sms', 'status' => 'failed'],
        ], $firstAttempt->json('data.deliveries'));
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

    public function test_a_rejected_email_does_not_prevent_sms_delivery(): void
    {
        Event::listen(MessageSending::class, static function (): bool {
            return false;
        });
        $this->fakeAcceptedSms();
        $orderId = $this->createOrder();

        $response = $this->sendAlert([$orderId], ['email', 'sms']);

        $response->assertStatus(207);
        $this->assertEqualsCanonicalizing([
            ['customer_id' => $this->customer->id, 'channel' => 'email', 'status' => 'failed'],
            ['customer_id' => $this->customer->id, 'channel' => 'sms', 'status' => 'sent'],
        ], $response->json('data.deliveries'));
        $this->assertDatabaseCount('alerts', 1);
        $this->assertDatabaseHas('alerts', ['order_id' => $orderId, 'channel' => 'sms']);
        $this->assertCount(0, $this->sentEmails());
        Http::assertSentCount(1);
    }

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

    public static function missingProductionSmsSettings(): array
    {
        return [
            'account SID' => ['services.twilio.sid'],
            'auth token' => ['services.twilio.token'],
            'sender' => ['services.twilio.from'],
        ];
    }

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

    public static function invalidChannels(): array
    {
        return [
            'empty' => [[]],
            'string' => ['email'],
            'unknown' => [['fax']],
            'duplicate' => [['sms', 'sms']],
        ];
    }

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

    private function fakeAcceptedSms(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response([
                'sid' => 'SM'.str_repeat('1', 32),
                'status' => 'queued',
            ], 201),
        ]);
    }
}
