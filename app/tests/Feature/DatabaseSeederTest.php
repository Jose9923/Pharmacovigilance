<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\AlertStatus;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

/**
 * Comprueba que las alertas de ejemplo concuerdan con los canales disponibles del cliente.
 */
#[Seeder(DatabaseSeeder::class)]
class DatabaseSeederTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * Prepara la base en memoria y las claves de prueba antes de cargar los datos de ejemplo.
     */
    protected function beforeRefreshingDatabase(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'app.key' => 'base64:' . base64_encode(random_bytes(32)),
            'jwt.secret' => bin2hex(random_bytes(32)),
        ]);
    }

    /**
     * Comprueba cómo cambia el estado de la compra de ejemplo al quitar o reponer el teléfono del cliente.
     */
    public function test_the_seeded_email_completes_the_order_only_when_sms_is_not_required(): void
    {
        $this->actingAs(User::where('username', 'operador')->firstOrFail(), 'api');
        $email = Alert::where('channel', 'email')->sole();
        $customerUrl = '/api/customers/' . $email->customer_id;
        $this->assertDatabaseCount('alert_statuses', 4);
        $this->assertDatabaseHas('alert_statuses', ['id' => AlertStatus::PENDING, 'name' => 'pending']);
        $this->assertDatabaseHas('alert_statuses', ['id' => AlertStatus::SENT, 'name' => 'sent']);
        $this->assertDatabaseHas('alert_statuses', ['id' => AlertStatus::EMAIL_PENDING, 'name' => 'email_pending']);
        $this->assertDatabaseHas('alert_statuses', ['id' => AlertStatus::SMS_PENDING, 'name' => 'sms_pending']);
        $this->assertDatabaseHas('orders', ['id' => $email->order_id, 'alert_status_id' => AlertStatus::SMS_PENDING]);

        $this->patchJson($customerUrl, ['phone' => null])->assertOk();
        $this->assertDatabaseHas('orders', ['id' => $email->order_id, 'alert_status_id' => AlertStatus::SENT]);

        $this->patchJson($customerUrl, ['phone' => '+12025550123'])->assertOk();
        $this->assertDatabaseHas('orders', ['id' => $email->order_id, 'alert_status_id' => AlertStatus::SMS_PENDING]);
    }
}
