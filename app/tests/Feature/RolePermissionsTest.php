<?php

namespace Tests\Feature;

use App\Models\Customer;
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
        $customer = $this->postJson('/api/customers', ['name' => 'Cliente', 'email' => 'cliente@example.test'])
            ->assertCreated()->json('data.id');
        $this->postJson('/api/users', ['username' => 'comprador', 'password' => self::PASSWORD, 'customer_id' => $customer])
            ->assertCreated()->assertJsonPath('data.role', 'cliente')->assertJsonPath('data.customer_id', $customer);
        $this->deleteJson('/api/customers/'.$customer)->assertOk();
        $this->assertDatabaseHas('users', ['username' => 'comprador', 'customer_id' => null]);
        $this->postJson('/api/alerts')->assertUnprocessable()->assertJsonValidationErrors('order_id');
        $this->postJson('/api/alerts/send')->assertUnprocessable()->assertJsonValidationErrors('order_ids');
    }

    public function test_customers_cannot_access_global_endpoints_even_if_staff_permissions_were_stored(): void
    {
        $reader = User::query()->create(['username' => 'lector', 'password' => self::PASSWORD]);
        $reader->assignedRole->permissions()->sync(DB::table('permissions')->pluck('id'));
        $login = $this->login($reader)->assertJsonPath('data.user.role', 'cliente');
        $this->assertSame(['orders.own.read'], $login->json('data.permissions'));
        $this->useToken($login->json('data.access_token'));

        foreach (['customers', 'customers/1', 'medications', 'medications/search?lot=demo', 'medications/1',
            'order-items', 'order-items/1', 'alerts', 'alerts/1', 'users', 'users/customer-options', 'roles', 'permissions'] as $path) {
            $this->getJson('/api/'.$path)->assertForbidden();
        }

        $this->patchJson('/api/users/'.$reader->id, ['role' => 'administrador'])->assertForbidden();
        $this->postJson('/api/customers')->assertForbidden();
        $this->postJson('/api/orders')->assertForbidden();
        $this->patchJson('/api/orders/999')->assertForbidden();
        $this->deleteJson('/api/orders/999')->assertForbidden();
        $this->postJson('/api/alerts')->assertForbidden();
        $this->postJson('/api/alerts/send')->assertForbidden();
        $this->assertDatabaseHas('users', [
            'id' => $reader->id,
            'role_id' => DB::table('roles')->where('name', 'cliente')->value('id'),
        ]);
    }

    public function test_anonymous_requests_receive_401_before_payload_validation(): void
    {
        $this->postJson('/api/alerts/send')->assertUnauthorized()
            ->assertJsonPath('success', false)->assertJsonPath('code', 401);
    }

    public function test_admin_can_link_and_reassign_a_customer_account_without_reissuing_its_token(): void
    {
        $admin = User::create(['username' => 'admin', 'password' => self::PASSWORD, 'role' => 'administrador']);
        $first = Customer::create(['name' => 'Primer cliente', 'email' => 'primero@example.test']);
        $second = Customer::create(['name' => 'Segundo cliente', 'email' => 'segundo@example.test']);
        $originalOrder = $first->orders()->create(['purchase_date' => '2024-04-01']);
        $otherOrder = $second->orders()->create(['purchase_date' => '2024-04-02']);
        $adminToken = $this->login($admin)->json('data.access_token');
        $this->useToken($adminToken);

        $options = $this->getJson('/api/users/customer-options')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([
            ['id' => $first->id, 'name' => $first->name], ['id' => $second->id, 'name' => $second->name],
        ], $options);
        $credentials = ['username' => 'comprador', 'password' => self::PASSWORD, 'role' => 'cliente'];
        foreach ([null, 999] as $invalidId) {
            $this->postJson('/api/users', [...$credentials, 'customer_id' => $invalidId])
                ->assertUnprocessable()->assertJsonValidationErrors('customer_id');
        }
        $id = $this->postJson('/api/users', [...$credentials, 'customer_id' => $first->id])
            ->assertCreated()->assertJsonPath('data.customer_id', $first->id)->json('data.id');
        $url = '/api/users/'.$id;
        $token = $this->login(User::findOrFail($id))->json('data.access_token');
        $this->useToken($token);
        $this->getJson('/api/orders/'.$originalOrder->id)->assertOk();
        $this->getJson('/api/orders/'.$otherOrder->id)->assertNotFound();

        $this->useToken($adminToken);
        $this->patchJson($url, ['customer_id' => null])->assertUnprocessable()->assertJsonValidationErrors('customer_id');
        $this->patchJson($url, ['customer_id' => $second->id])->assertOk()->assertJsonPath('data.customer_id', $second->id);
        $this->useToken($token);
        $this->getJson('/api/orders/'.$originalOrder->id)->assertNotFound();
        $this->getJson('/api/orders/'.$otherOrder->id)->assertOk();

        $this->useToken($adminToken);
        $this->patchJson($url, ['role' => 'operador'])->assertOk()->assertJsonPath('data.role', 'operador');
        $this->assertDatabaseHas('users', ['id' => $id, 'customer_id' => null]);
        $this->patchJson($url, ['role' => 'cliente'])->assertUnprocessable()->assertJsonValidationErrors('customer_id');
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
        $orderId = $this->postJson('/api/orders', [
            'customer_id' => $customerId, 'purchase_date' => date('Y-m-d'), 'medication_ids' => [$medicationId],
        ])
            ->assertCreated()->json('data.id');
        $itemId = $this->postJson('/api/order-items', ['order_id' => $orderId, 'medication_id' => $medicationId])
            ->assertCreated()->json('data.id');
        $this->getJson('/api/orders/'.$orderId)->assertOk()
            ->assertJsonPath('data.medications.0.id', $medicationId)
            ->assertJsonPath('data.medications.1.pivot.id', $itemId);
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
        $customer = Customer::create(['name' => 'Comprador', 'email' => 'comprador@example.test']);
        $this->patchJson('/api/users/'.$reader->id, ['role' => 'cliente', 'customer_id' => $customer->id])->assertOk();
        $this->useToken($refresh->json('data.access_token'));
        $this->getJson('/api/users')->assertForbidden()->assertJsonPath('success', false)->assertJsonPath('code', 403);
    }

    public function test_only_admins_can_list_roles_list_permissions_and_replace_role_permissions(): void
    {
        $this->getJson('/api/roles')->assertUnauthorized();
        $this->getJson('/api/permissions')->assertUnauthorized();
        $this->putJson('/api/roles/cliente/permissions')->assertUnauthorized();

        $admin = User::query()->create(['username' => 'admin', 'password' => self::PASSWORD, 'role' => 'administrador']);
        $operator = User::query()->create(['username' => 'operador', 'password' => self::PASSWORD, 'role' => 'operador']);
        $adminToken = $this->login($admin)->json('data.access_token');
        $this->useToken($adminToken);
        $roles = collect($this->getJson('/api/roles')->assertOk()->json('data'))->pluck('permissions', 'name')->all();
        $this->assertEqualsCanonicalizing(['administrador', 'operador', 'cliente'], array_keys($roles));
        $this->assertEqualsCanonicalizing(self::ADMIN_PERMISSIONS, $roles['administrador']);
        $this->assertSame(['orders.own.read'], $roles['cliente']);
        $this->assertEqualsCanonicalizing([...self::ADMIN_PERMISSIONS, 'orders.own.read'], $this->getJson('/api/permissions')->assertOk()->json('data'));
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

        $account = $this->postJson('/api/users', ['username' => 'lector', 'password' => self::PASSWORD, 'role' => 'operador'])
            ->assertCreated()->json('data.id');
        $this->patchJson('/api/users/'.$account, ['username' => 'lector-editado'])->assertOk();
        $this->postJson('/api/users', ['username' => 'nuevo-admin', 'password' => self::PASSWORD, 'role' => 'administrador'])
            ->assertForbidden();
        $this->patchJson('/api/users/'.$account, ['role' => 'administrador'])->assertForbidden();
        $this->patchJson('/api/users/'.$admin->id, ['password' => 'otra-clave-de-prueba'])->assertForbidden();
        $this->deleteJson('/api/users/'.$admin->id)->assertForbidden();
        $this->assertDatabaseMissing('users', ['username' => 'nuevo-admin']);
        $this->assertSame('operador', User::query()->findOrFail($account)->role);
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
            $error = $this->putJson('/api/roles/operador/permissions', $payload)->assertUnprocessable();
            $this->assertNotEmpty($error->json('errors'));
            $roles = collect($this->getJson('/api/roles')->assertOk()->json('data'))->pluck('permissions', 'name');
            $this->assertEqualsCanonicalizing(['operations.read', 'operations.write', 'alerts.send'], $roles['operador']);
        }

        $this->putJson('/api/roles/inexistente/permissions', ['permissions' => ['operations.read']])->assertNotFound();
    }

    public function test_own_orders_permission_can_be_revoked_but_cannot_be_exchanged_for_staff_permissions(): void
    {
        $admin = User::create(['username' => 'admin', 'password' => self::PASSWORD, 'role' => 'administrador']);
        $customer = Customer::create(['name' => 'Client', 'email' => 'client@example.test']);
        $order = $customer->orders()->create(['purchase_date' => '2024-04-01']);
        $account = User::create([
            'username' => 'client', 'password' => self::PASSWORD, 'role' => 'cliente', 'customer_id' => $customer->id,
        ]);
        $adminToken = $this->login($admin)->json('data.access_token');
        $token = $this->login($account)->json('data.access_token');
        $this->useToken($adminToken);
        $this->putJson('/api/roles/cliente/permissions', ['permissions' => ['operations.read']])
            ->assertUnprocessable()->assertJsonValidationErrors('permissions');
        $this->putJson('/api/roles/operador/permissions', ['permissions' => ['orders.own.read']])
            ->assertUnprocessable()->assertJsonValidationErrors('permissions');

        $this->putJson('/api/roles/cliente/permissions', ['permissions' => []])->assertOk();
        $this->useToken($token);
        foreach (['/api/orders', '/api/orders/export', '/api/orders/'.$order->id] as $path) {
            $this->getJson($path)->assertForbidden();
        }
        $this->useToken($adminToken);
        $this->putJson('/api/roles/cliente/permissions', ['permissions' => ['orders.own.read']])->assertOk();
        $this->useToken($token);
        $this->getJson('/api/orders/'.$order->id)->assertOk();
    }

    public function test_replacing_permissions_applies_to_issued_tokens_login_and_refresh_and_survives_reseeding(): void
    {
        $admin = User::query()->create(['username' => 'admin', 'password' => self::PASSWORD, 'role' => 'administrador']);
        $reader = User::query()->create(['username' => 'operador', 'password' => self::PASSWORD, 'role' => 'operador']);
        $customer = Customer::create(['name' => 'Cliente', 'email' => 'cliente@example.test']);
        $adminToken = $this->login($admin)->json('data.access_token');
        $readerToken = $this->login($reader)->json('data.access_token');
        $this->useToken($readerToken);
        $this->deleteJson('/api/customers/'.$customer->id)->assertForbidden();

        $this->useToken($adminToken);
        $this->putJson('/api/roles/operador/permissions', ['permissions' => ['operations.delete']])->assertOk();
        $this->useToken($readerToken);
        $this->getJson('/api/customers')->assertForbidden();
        $this->deleteJson('/api/customers/'.$customer->id)->assertOk();
        $this->login($reader)->assertJsonPath('data.permissions', ['operations.delete']);

        $this->useToken($adminToken);
        $this->putJson('/api/roles/operador/permissions', ['permissions' => []])->assertOk();
        $this->seed();
        $this->useToken($readerToken);
        $this->deleteJson('/api/customers/'.$customer->id)->assertForbidden();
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
