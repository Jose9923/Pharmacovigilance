<?php

namespace Tests\Feature\Roles;

use App\Models\Customer;
use App\Models\User;

class RolePermissionsTest extends RoleTestCase
{
    public function test_admin_can_view_the_catalog_and_replace_permissions(): void
    {
        $admin = $this->staff('administrador');
        $adminToken = $this->tokenFor($admin);
        $this->useToken($adminToken);

        $catalog = $this->getJson('/api/roles');
        $catalog->assertOk();
        $roles = $catalog->collect('data')->pluck('permissions', 'name');
        $this->assertEqualsCanonicalizing(['administrador', 'operador', 'cliente'], $roles->keys()->all());
        $this->assertEqualsCanonicalizing(self::ADMIN_PERMISSIONS, $roles['administrador']);
        $this->assertSame(['orders.own.read'], $roles['cliente']);

        $permissions = $this->getJson('/api/permissions');
        $permissions->assertOk();
        $this->assertEqualsCanonicalizing([...self::ADMIN_PERMISSIONS, 'orders.own.read'], $permissions->json('data'));

        $this->putJson('/api/roles/administrador/permissions', ['permissions' => []])->assertOk();
        $this->useToken($adminToken);
        $this->putJson('/api/roles/administrador/permissions', ['permissions' => self::ADMIN_PERMISSIONS])->assertOk();
    }

    public function test_guests_and_operators_cannot_manage_role_permissions(): void
    {
        $this->getJson('/api/roles')->assertUnauthorized();
        $this->getJson('/api/permissions')->assertUnauthorized();
        $this->putJson('/api/roles/cliente/permissions')->assertUnauthorized();

        $admin = $this->staff('administrador');
        $operator = $this->staff('operador');
        $this->useToken($this->tokenFor($admin));
        $this->putJson('/api/roles/operador/permissions', ['permissions' => self::ADMIN_PERMISSIONS])->assertOk();

        $this->useToken($this->tokenFor($operator));
        $this->getJson('/api/roles')->assertForbidden();
        $this->getJson('/api/permissions')->assertForbidden();
        $this->putJson('/api/roles/operador/permissions', ['permissions' => []])->assertForbidden();
    }

    public function test_invalid_replacements_preserve_existing_permissions(): void
    {
        $admin = $this->staff('administrador');
        $this->useToken($this->tokenFor($admin));
        $invalidPayloads = [
            [],
            ['permissions' => (object) []],
            ['permissions' => ['alerts.send', 'alerts.send']],
            ['permissions' => ['alerts.send', 'unknown']],
        ];

        foreach ($invalidPayloads as $payload) {
            $response = $this->putJson('/api/roles/operador/permissions', $payload);

            $response->assertUnprocessable();
            $this->assertNotEmpty($response->json('errors'));

            $catalog = $this->getJson('/api/roles');
            $catalog->assertOk();
            $roles = $catalog->collect('data')->pluck('permissions', 'name');
            $this->assertEqualsCanonicalizing(self::OPERATOR_PERMISSIONS, $roles['operador']);
        }

        $this->putJson('/api/roles/inexistente/permissions', ['permissions' => ['operations.read']])->assertNotFound();
    }

    public function test_customer_permissions_cannot_be_exchanged_for_staff_permissions(): void
    {
        $admin = $this->staff('administrador');
        $this->useToken($this->tokenFor($admin));

        $customer = $this->putJson('/api/roles/cliente/permissions', ['permissions' => ['operations.read']]);
        $customer->assertUnprocessable();
        $customer->assertJsonValidationErrors('permissions');

        $operator = $this->putJson('/api/roles/operador/permissions', ['permissions' => ['orders.own.read']]);
        $operator->assertUnprocessable();
        $operator->assertJsonValidationErrors('permissions');
    }

    public function test_own_orders_access_can_be_revoked_and_restored_on_the_same_token(): void
    {
        $admin = $this->staff('administrador');
        $customer = Customer::create(['name' => 'Client', 'email' => 'client@example.test']);
        $order = $customer->orders()->create(['purchase_date' => '2024-04-01']);
        $account = User::create([
            'username' => 'client',
            'password' => self::PASSWORD,
            'role' => 'cliente',
            'customer_id' => $customer->id,
        ]);
        $adminToken = $this->tokenFor($admin);
        $accountToken = $this->tokenFor($account);

        $this->useToken($adminToken);
        $this->putJson('/api/roles/cliente/permissions', ['permissions' => []])->assertOk();

        $this->useToken($accountToken);
        $this->getJson('/api/orders')->assertForbidden();
        $this->getJson('/api/orders/export')->assertForbidden();
        $this->getJson('/api/orders/'.$order->id)->assertForbidden();

        $this->useToken($adminToken);
        $this->putJson('/api/roles/cliente/permissions', ['permissions' => ['orders.own.read']])->assertOk();

        $this->useToken($accountToken);
        $this->getJson('/api/orders/'.$order->id)->assertOk();
    }

    public function test_permission_changes_apply_to_tokens_and_survive_reseeding(): void
    {
        $admin = $this->staff('administrador');
        $operator = $this->staff('operador');
        $customer = Customer::create(['name' => 'Cliente', 'email' => 'cliente@example.test']);
        $customerUrl = '/api/customers/'.$customer->id;
        $permissionsUrl = '/api/roles/operador/permissions';
        $adminToken = $this->tokenFor($admin);
        $operatorToken = $this->tokenFor($operator);

        $this->useToken($operatorToken);
        $this->deleteJson($customerUrl)->assertForbidden();

        $this->useToken($adminToken);
        $this->putJson($permissionsUrl, ['permissions' => ['operations.delete']])->assertOk();

        $this->useToken($operatorToken);
        $this->getJson('/api/customers')->assertForbidden();
        $this->deleteJson($customerUrl)->assertOk();
        $this->login($operator)->assertJsonPath('data.permissions', ['operations.delete']);

        $this->useToken($adminToken);
        $this->putJson($permissionsUrl, ['permissions' => []])->assertOk();
        $this->seed();

        $this->useToken($operatorToken);
        $this->deleteJson($customerUrl)->assertForbidden();
        $this->getJson('/api/customers')->assertForbidden();

        $refresh = $this->postJson('/api/refresh');
        $refresh->assertOk();
        $refresh->assertJsonPath('data.permissions', []);
        $this->login($operator)->assertJsonPath('data.permissions', []);
    }
}
