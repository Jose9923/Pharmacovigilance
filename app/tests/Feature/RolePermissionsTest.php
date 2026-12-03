<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPOpenSourceSaver\JWTAuth\JWT;
use Tests\TestCase;

class RolePermissionsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'clave-segura-de-prueba';

    private const ADMIN_PERMISSIONS = [
        'operations.read', 'operations.write', 'operations.delete', 'alerts.manage', 'alerts.send', 'users.manage',
    ];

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
        ]);
    }

    public function test_administrators_can_manage_users_operational_records_and_alerts(): void
    {
        $admin = User::query()->create(['username' => 'admin', 'password' => self::PASSWORD, 'role' => 'administrador']);
        $login = $this->login($admin)->assertJsonPath('data.user.role', 'administrador');
        $this->assertEqualsCanonicalizing(self::ADMIN_PERMISSIONS, $login->json('data.permissions'));
        $this->useToken($login->json('data.access_token'));

        $this->getJson('/api/users')->assertOk();
        $this->postJson('/api/users', ['username' => 'lector', 'password' => self::PASSWORD])->assertCreated();
        $this->assertDatabaseHas('users', [
            'username' => 'lector',
            'role_id' => DB::table('roles')->where('name', 'consulta')->value('id'),
        ]);
        $customer = $this->postJson('/api/customers', ['name' => 'Cliente', 'email' => 'cliente@example.test'])
            ->assertCreated()->json('data.id');
        $this->deleteJson('/api/customers/'.$customer)->assertOk();
        $this->postJson('/api/alerts')->assertUnprocessable()->assertJsonValidationErrors('order_id');
        $this->postJson('/api/alerts/send')->assertUnprocessable()->assertJsonValidationErrors('order_ids');
    }

    public function test_consulta_can_read_operational_records_but_cannot_write_or_administer_users(): void
    {
        $reader = User::query()->create(['username' => 'lector', 'password' => self::PASSWORD]);
        $login = $this->login($reader)->assertJsonPath('data.user.role', 'consulta');
        $this->assertSame(['operations.read'], $login->json('data.permissions'));
        $this->useToken($login->json('data.access_token'));

        foreach (['customers', 'medications', 'orders', 'order-items', 'alerts', 'medications/search?lot=demo'] as $path) {
            $this->getJson('/api/'.$path)->assertOk();
        }

        $this->getJson('/api/users')->assertForbidden();
        $this->patchJson('/api/users/'.$reader->id, ['role' => 'administrador'])->assertForbidden();
        $this->postJson('/api/customers')->assertForbidden();
        $this->deleteJson('/api/orders/999')->assertForbidden();
        $this->postJson('/api/alerts')->assertForbidden();
        $this->postJson('/api/alerts/send')->assertForbidden();
        $this->assertDatabaseHas('users', [
            'id' => $reader->id,
            'role_id' => DB::table('roles')->where('name', 'consulta')->value('id'),
        ]);
    }

    public function test_anonymous_requests_receive_401_before_payload_validation(): void
    {
        $this->postJson('/api/alerts/send')->assertUnauthorized()
            ->assertJsonPath('success', false)->assertJsonPath('code', 401);
    }

    public function test_operators_can_record_purchases_and_send_alerts_but_cannot_delete_or_administer(): void
    {
        $operator = User::query()->create(['username' => 'operador', 'password' => self::PASSWORD, 'role' => 'operador']);
        $login = $this->login($operator)->assertJsonPath('data.user.role', 'operador');
        $this->assertEqualsCanonicalizing(['operations.read', 'operations.write', 'alerts.send'], $login->json('data.permissions'));
        $this->useToken($login->json('data.access_token'));

        $customerId = $this->postJson('/api/customers', ['name' => 'Cliente', 'email' => 'cliente@example.test'])
            ->assertCreated()->json('data.id');
        $medicationId = $this->postJson('/api/medications', ['name' => 'Medicamento', 'lot_number' => 'A-101'])
            ->assertCreated()->json('data.id');
        $orderId = $this->postJson('/api/orders', ['customer_id' => $customerId, 'purchase_date' => date('Y-m-d')])
            ->assertCreated()->json('data.id');
        $itemId = $this->postJson('/api/order-items', ['order_id' => $orderId, 'medication_id' => $medicationId])
            ->assertCreated()->json('data.id');
        $this->getJson('/api/orders/'.$orderId)->assertOk()
            ->assertJsonPath('data.medications.0.id', $medicationId)
            ->assertJsonPath('data.medications.0.pivot.id', $itemId);
        $this->postJson('/api/alerts/send', ['lot' => 'A-101', 'order_ids' => [$orderId]])
            ->assertOk()->assertJsonPath('data.sent_customers', 1);
        $this->assertDatabaseHas('alerts', ['order_id' => $orderId, 'user_id' => $operator->id]);

        $this->deleteJson('/api/orders/'.$orderId)->assertForbidden();
        $this->postJson('/api/alerts')->assertForbidden();
        $this->getJson('/api/users')->assertForbidden();
    }

    public function test_role_changes_take_effect_on_an_existing_bearer_and_are_reported_on_refresh(): void
    {
        $admin = User::query()->create(['username' => 'admin', 'password' => self::PASSWORD, 'role' => 'administrador']);
        $reader = User::query()->create(['username' => 'lector', 'password' => self::PASSWORD]);
        $adminToken = $this->login($admin)->json('data.access_token');
        $readerToken = $this->login($reader)->json('data.access_token');
        $this->useToken($readerToken);
        $this->getJson('/api/users')->assertForbidden()->assertJsonPath('code', 403);

        $this->useToken($adminToken);
        $this->patchJson('/api/users/'.$reader->id, ['role' => 'administrador'])->assertOk();
        $this->useToken($readerToken);
        $this->getJson('/api/users')->assertOk();
        $refresh = $this->postJson('/api/refresh')->assertOk()->assertJsonPath('data.user.role', 'administrador');
        $this->assertEqualsCanonicalizing(self::ADMIN_PERMISSIONS, $refresh->json('data.permissions'));

        $this->useToken($adminToken);
        $this->patchJson('/api/users/'.$reader->id, ['role' => 'consulta'])->assertOk();
        $this->useToken($refresh->json('data.access_token'));
        $this->getJson('/api/users')->assertForbidden()->assertJsonPath('success', false)->assertJsonPath('code', 403);
    }

    public function test_only_admins_can_list_roles_list_permissions_and_replace_role_permissions(): void
    {
        $this->getJson('/api/roles')->assertUnauthorized();
        $this->getJson('/api/permissions')->assertUnauthorized();
        $this->putJson('/api/roles/consulta/permissions')->assertUnauthorized();

        $admin = User::query()->create(['username' => 'admin', 'password' => self::PASSWORD, 'role' => 'administrador']);
        $operator = User::query()->create(['username' => 'operador', 'password' => self::PASSWORD, 'role' => 'operador']);
        $adminToken = $this->login($admin)->json('data.access_token');
        $this->useToken($adminToken);
        $roles = collect($this->getJson('/api/roles')->assertOk()->json('data'))->pluck('permissions', 'name')->all();
        $this->assertEqualsCanonicalizing(['administrador', 'operador', 'consulta'], array_keys($roles));
        $this->assertEqualsCanonicalizing(self::ADMIN_PERMISSIONS, $roles['administrador']);
        $this->assertSame(['operations.read'], $roles['consulta']);
        $this->assertEqualsCanonicalizing(self::ADMIN_PERMISSIONS, $this->getJson('/api/permissions')->assertOk()->json('data'));
        $this->putJson('/api/roles/operador/permissions', ['permissions' => self::ADMIN_PERMISSIONS])->assertOk();

        $this->useToken($this->login($operator)->json('data.access_token'));
        $this->getJson('/api/roles')->assertForbidden();
        $this->getJson('/api/permissions')->assertForbidden();
        $this->putJson('/api/roles/operador/permissions', ['permissions' => []])->assertForbidden();

        $this->useToken($adminToken);
        $this->putJson('/api/roles/administrador/permissions', ['permissions' => []])->assertOk();
        $this->useToken($adminToken);
        $this->putJson('/api/roles/administrador/permissions', ['permissions' => self::ADMIN_PERMISSIONS])->assertOk();
    }

    public function test_delegated_user_management_excludes_admin_accounts_and_admin_promotions(): void
    {
        $admin = User::query()->create(['username' => 'admin', 'password' => self::PASSWORD, 'role' => 'administrador']);
        $operator = User::query()->create(['username' => 'operador', 'password' => self::PASSWORD, 'role' => 'operador']);
        $this->useToken($this->login($admin)->json('data.access_token'));
        $this->putJson('/api/roles/operador/permissions', ['permissions' => ['users.manage']])->assertOk();
        $this->useToken($this->login($operator)->json('data.access_token'));

        $account = $this->postJson('/api/users', ['username' => 'lector', 'password' => self::PASSWORD])
            ->assertCreated()->json('data.id');
        $this->patchJson('/api/users/'.$account, ['username' => 'lector-editado'])->assertOk();
        $this->postJson('/api/users', ['username' => 'nuevo-admin', 'password' => self::PASSWORD, 'role' => 'administrador'])
            ->assertForbidden();
        $this->patchJson('/api/users/'.$account, ['role' => 'administrador'])->assertForbidden();
        $this->patchJson('/api/users/'.$admin->id, ['password' => 'otra-clave-de-prueba'])->assertForbidden();
        $this->deleteJson('/api/users/'.$admin->id)->assertForbidden();
        $this->assertDatabaseMissing('users', ['username' => 'nuevo-admin']);
        $this->assertSame('consulta', User::query()->findOrFail($account)->role);
        $this->login($admin)->assertJsonPath('data.user.role', 'administrador');
    }

    public function test_invalid_replacements_keep_the_previous_permissions(): void
    {
        $admin = User::query()->create(['username' => 'admin', 'password' => self::PASSWORD, 'role' => 'administrador']);
        $this->useToken($this->login($admin)->json('data.access_token'));

        $invalidPayloads = [
            [],
            ['permissions' => (object) []],
            ['permissions' => ['alerts.send', 'alerts.send']],
            ['permissions' => ['alerts.send', 'unknown']],
        ];

        foreach ($invalidPayloads as $payload) {
            $error = $this->putJson('/api/roles/consulta/permissions', $payload)->assertUnprocessable();
            $this->assertNotEmpty($error->json('errors'));
            $roles = collect($this->getJson('/api/roles')->assertOk()->json('data'))->pluck('permissions', 'name');
            $this->assertSame(['operations.read'], $roles['consulta']);
        }

        $this->putJson('/api/roles/inexistente/permissions', ['permissions' => ['operations.read']])->assertNotFound();
    }

    public function test_replacing_permissions_applies_to_issued_tokens_login_and_refresh_and_survives_reseeding(): void
    {
        $admin = User::query()->create(['username' => 'admin', 'password' => self::PASSWORD, 'role' => 'administrador']);
        $reader = User::query()->create(['username' => 'lector', 'password' => self::PASSWORD, 'role' => 'consulta']);
        $adminToken = $this->login($admin)->json('data.access_token');
        $readerToken = $this->login($reader)->json('data.access_token');
        $this->useToken($readerToken);
        $this->postJson('/api/customers')->assertForbidden();

        $this->useToken($adminToken);
        $this->putJson('/api/roles/consulta/permissions', ['permissions' => ['operations.write']])->assertOk();
        $this->useToken($readerToken);
        $this->getJson('/api/customers')->assertForbidden();
        $this->postJson('/api/customers', ['name' => 'Cliente', 'email' => 'cliente@example.test'])->assertCreated();
        $this->login($reader)->assertJsonPath('data.permissions', ['operations.write']);

        $this->useToken($adminToken);
        $this->putJson('/api/roles/consulta/permissions', ['permissions' => []])->assertOk();
        $this->seed();
        $this->useToken($readerToken);
        $this->postJson('/api/customers')->assertForbidden();
        $this->getJson('/api/customers')->assertForbidden();
        $this->postJson('/api/refresh')->assertOk()->assertJsonPath('data.permissions', []);
        $this->login($reader)->assertJsonPath('data.permissions', []);
    }

    private function login(User $user): TestResponse
    {
        return $this->postJson('/api/login', ['username' => $user->username, 'password' => self::PASSWORD])->assertOk();
    }

    private function useToken(string $token): void
    {
        Auth::forgetGuards();
        $this->app->make(JWT::class)->unsetToken();
        $this->withToken($token);
    }
}
