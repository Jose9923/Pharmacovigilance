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

/**
 * Prepara compras y transportes de prueba para comprobar el envío y el historial de alertas.
 */
abstract class AlertTestCase extends TestCase
{
    use RefreshDatabase;

    protected const LOT = 'LOT-013';

    protected const EMAIL_MESSAGE = 'Please contact the pharmacy about your purchase.';

    protected const PHONE = '+12025550123';

    protected Customer $customer;

    protected Medication $medication;

    protected User $operator;

    /**
     * Aísla la cola, el correo y las credenciales de SMS de los servicios reales.
     */
    protected function beforeRefreshingDatabase(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'app.key' => 'base64:' . base64_encode(random_bytes(32)),
            'jwt.secret' => bin2hex(random_bytes(32)),
            'jwt.algo' => 'HS256',
            'cache.default' => 'array',
            'cache.stores.database.connection' => 'sqlite',
            'queue.connections.database.connection' => 'sqlite',
            'queue.failed.database' => 'sqlite',
            'mail.default' => 'array',
            'mail.from.address' => 'farmacia@example.test',
            'services.twilio.sid' => 'AC' . str_repeat('0', 32),
            'services.twilio.token' => 'token-de-prueba',
            'services.twilio.from' => '+12025550124',
            'services.twilio.trial_mode' => false,
        ]);
    }

    /**
     * Autentica un operador y prepara el cliente, el medicamento y el lote usados en los envíos.
     */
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

    /**
     * Registra una compra de un medicamento y devuelve el identificador del pedido.
     *
     * @param Customer|null $customer Cliente de la compra, o el del caso si se omite.
     * @param string|null $purchasedAt Fecha de compra, o la del día si se omite.
     * @param Medication|null $medication Medicamento utilizado en la compra de prueba.
     *
     * @return int Identificador del pedido creado.
     */
    protected function createOrder(
        ?Customer $customer = null,
        ?string $purchasedAt = null,
        ?Medication $medication = null
    ): int {
        $customer ??= $this->customer;
        $medication ??= $this->medication;
        $order = $customer->orders()->create(['purchase_date' => $purchasedAt ?? date('Y-m-d')]);
        $order->items()->create(['medication_id' => $medication->id]);

        return $order->id;
    }

    /**
     * Recupera los mensajes aceptados por el transporte de correo en memoria.
     *
     * @return Collection<int, \Symfony\Component\Mailer\SentMessage> Mensajes del transporte de prueba.
     */
    protected function sentEmails(): Collection
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages();
    }

    /**
     * Procesa la cola de alertas mediante el mismo comando que invoca el programador.
     */
    protected function runEmailWorker(): void
    {
        $this->artisan('alerts:process-emails')->assertSuccessful();
    }
}
