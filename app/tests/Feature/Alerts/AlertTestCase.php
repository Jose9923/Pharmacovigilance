<?php

namespace Tests\Feature\Alerts;

use App\Models\Customer;
use App\Models\Medication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

abstract class AlertTestCase extends TestCase
{
    use RefreshDatabase;

    protected const LOT = 'LOT-013';

    protected const EMAIL_MESSAGE = 'Please contact the pharmacy about your purchase.';

    protected const PHONE = '+12025550123';

    protected Customer $customer;

    protected Medication $medication;

    protected User $operator;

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
            'cache.stores.database.connection' => 'sqlite',
            'queue.connections.database.connection' => 'sqlite',
            'queue.failed.database' => 'sqlite',
            'mail.default' => 'array',
            'mail.from.address' => 'farmacia@example.test',
            'services.twilio.sid' => 'AC'.str_repeat('0', 32),
            'services.twilio.token' => 'token-de-prueba',
            'services.twilio.from' => '+12025550124',
            'services.twilio.trial_mode' => false,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();

        $this->operator = User::query()->create([
            'username' => 'operador',
            'password' => 'clave-de-prueba',
            'role' => 'operador',
        ]);
        $this->actingAs($this->operator, 'api');

        $this->customer = Customer::query()->create([
            'name' => 'Cliente',
            'email' => 'cliente@example.test',
            'phone' => self::PHONE,
        ]);
        $this->medication = Medication::query()->create([
            'name' => 'Medicamento',
            'lot_number' => self::LOT,
        ]);
    }

    protected function createOrder(?Customer $customer = null, ?string $purchasedAt = null, ?Medication $medication = null): int
    {
        $customer ??= $this->customer;
        $medication ??= $this->medication;
        $order = $customer->orders()->create(['purchase_date' => $purchasedAt ?? date('Y-m-d')]);
        $order->items()->create(['medication_id' => $medication->id]);

        return $order->id;
    }

    protected function sentEmails(): Collection
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages();
    }

    protected function runEmailWorker(): void
    {
        $this->artisan('alerts:process-emails')->assertSuccessful();
    }
}
