<?php

namespace Tests\Feature\Roles;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Comprueba los límites de acceso de administradores, operadores y clientes.
 */
class RoleAccessTest extends RoleTestCase
{
    /**
     * Comprueba las operaciones de administración sobre usuarios, clientes y alertas.
     */
    public function test_admin_can_manage_users_customers_and_alerts(): void
    {
        $admin = $this->staff('administrador');
        $login = $this->login($admin);

        $login->assertJsonPath('data.user.role', 'administrador');
        $this->assertEqualsCanonicalizing(self::ADMIN_PERMISSIONS, $login->json('data.permissions'));

        $this->useToken($login->json('data.access_token'));
        $this->getJson('/api/users')->assertOk();
        $customer = $this->postJson('/api/customers', [
            'name' => 'Cliente',
            'email' => 'cliente@example.test',
        ]);
        $customer->assertCreated();
        $customerId = $customer->json('data.id');

        $account = $this->postJson('/api/users', [
            'username' => 'comprador',
            'password' => self::PASSWORD,
            'customer_id' => $customerId,
        ]);

        $account->assertCreated();
        $account->assertJsonPath('data.role', 'cliente');
        $account->assertJsonPath('data.customer_id', $customerId);

        $this->deleteJson('/api/customers/' . $customerId)->assertOk();
        $this->assertDatabaseHas('users', ['username' => 'comprador', 'customer_id' => null]);

        $alert = $this->postJson('/api/alerts');
        $alert->assertUnprocessable();
        $alert->assertJsonValidationErrors('order_id');

        $send = $this->postJson('/api/alerts/send');
        $send->assertUnprocessable();
        $send->assertJsonValidationErrors('order_ids');
    }

    /**
     * Verifica que asignar permisos internos al rol cliente en la base de datos no habilita esas operaciones.
     */
    public function test_customers_cannot_use_staff_permissions_stored_in_the_database(): void
    {
        $customer = User::create(['username' => 'comprador', 'password' => self::PASSWORD]);
        $customerRoleId = $customer->role_id;
        $customer->assignedRole->permissions()->sync(DB::table('permissions')->pluck('id'));

        $login = $this->login($customer);

        $login->assertJsonPath('data.user.role', 'cliente');
        $this->assertSame(['orders.own.read'], $login->json('data.permissions'));
        $this->useToken($login->json('data.access_token'));

        $staffPaths = [
            'customers',
            'customers/1',
            'medications',
            'medications/1',
            'medications/search?lot=demo',
            'order-items',
            'order-items/1',
            'alerts',
            'alerts/1',
            'users',
            'users/customer-options',
            'roles',
            'permissions',
        ];
        foreach ($staffPaths as $path) {
            $this->getJson('/api/' . $path)->assertForbidden();
        }

        $this->patchJson('/api/users/' . $customer->id, ['role' => 'administrador'])->assertForbidden();
        $this->postJson('/api/customers')->assertForbidden();
        $this->postJson('/api/orders')->assertForbidden();
        $this->patchJson('/api/orders/999')->assertForbidden();
        $this->deleteJson('/api/orders/999')->assertForbidden();
        $this->postJson('/api/alerts')->assertForbidden();
        $this->postJson('/api/alerts/send')->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $customer->id, 'role_id' => $customerRoleId]);
    }

    /**
     * Comprueba que la autenticación se exige antes de validar los datos de una petición.
     */
    public function test_guest_is_rejected_before_payload_validation(): void
    {
        $response = $this->postJson('/api/alerts/send');

        $response->assertUnauthorized();
        $response->assertJsonPath('success', false);
        $response->assertJsonPath('code', 401);
    }

    /**
     * Comprueba que la cuenta de tipo cliente debe apuntar a un cliente existente.
     */
    public function test_customer_accounts_require_an_existing_customer(): void
    {
        $admin = $this->staff('administrador');
        $this->useToken($this->tokenFor($admin));
        $first = Customer::create(['name' => 'Primer cliente', 'email' => 'primero@example.test']);
        $second = Customer::create(['name' => 'Segundo cliente', 'email' => 'segundo@example.test']);
        $credentials = ['username' => 'comprador', 'password' => self::PASSWORD, 'role' => 'cliente'];

        $options = $this->getJson('/api/users/customer-options');

        $options->assertOk();
        $this->assertEqualsCanonicalizing([
            ['id' => $first->id, 'name' => $first->name],
            ['id' => $second->id, 'name' => $second->name],
        ], $options->json('data'));

        foreach ([null, 999] as $invalidId) {
            $response = $this->postJson('/api/users', [...$credentials, 'customer_id' => $invalidId]);
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors('customer_id');
        }

        $created = $this->postJson('/api/users', [...$credentials, 'customer_id' => $first->id]);
        $created->assertCreated();
        $created->assertJsonPath('data.customer_id', $first->id);
        $accountId = $created->json('data.id');
        $url = '/api/users/' . $accountId;

        $unlink = $this->patchJson($url, ['customer_id' => null]);
        $unlink->assertUnprocessable();
        $unlink->assertJsonValidationErrors('customer_id');

        $promote = $this->patchJson($url, ['role' => 'operador']);
        $promote->assertOk();
        $promote->assertJsonPath('data.role', 'operador');
        $this->assertDatabaseHas('users', ['id' => $accountId, 'customer_id' => null]);

        $restore = $this->patchJson($url, ['role' => 'cliente']);
        $restore->assertUnprocessable();
        $restore->assertJsonValidationErrors('customer_id');
    }

    /**
     * Verifica que cambiar el cliente asociado cambia las compras visibles con el mismo token.
     */
    public function test_reassigning_a_customer_updates_access_on_the_same_token(): void
    {
        $admin = $this->staff('administrador');
        $first = Customer::create(['name' => 'Primer cliente', 'email' => 'primero@example.test']);
        $second = Customer::create(['name' => 'Segundo cliente', 'email' => 'segundo@example.test']);
        $original = $first->orders()->create(['purchase_date' => '2024-04-01']);
        $other = $second->orders()->create(['purchase_date' => '2024-04-02']);
        $account = User::create([
            'username' => 'comprador',
            'password' => self::PASSWORD,
            'role' => 'cliente',
            'customer_id' => $first->id,
        ]);
        $customerToken = $this->tokenFor($account);

        $this->useToken($customerToken);
        $this->getJson('/api/orders/' . $original->id)->assertOk();
        $this->getJson('/api/orders/' . $other->id)->assertNotFound();

        $this->useToken($this->tokenFor($admin));
        $response = $this->patchJson('/api/users/' . $account->id, ['customer_id' => $second->id]);
        $response->assertOk();
        $response->assertJsonPath('data.customer_id', $second->id);

        $this->useToken($customerToken);
        $this->getJson('/api/orders/' . $original->id)->assertNotFound();
        $this->getJson('/api/orders/' . $other->id)->assertOk();
    }

    /**
     * Comprueba que un operador puede registrar una compra y solicitar la alerta correspondiente.
     */
    public function test_operator_can_record_purchases_and_send_alerts(): void
    {
        $operator = $this->staff('operador');
        $login = $this->login($operator);

        $login->assertJsonPath('data.user.role', 'operador');
        $this->assertEqualsCanonicalizing(self::OPERATOR_PERMISSIONS, $login->json('data.permissions'));
        $this->useToken($login->json('data.access_token'));

        $customer = $this->postJson('/api/customers', ['name' => 'Cliente', 'email' => 'cliente@example.test']);
        $customer->assertCreated();
        $medication = $this->postJson('/api/medications', ['name' => 'Medicamento', 'lot_number' => 'A-101']);
        $medication->assertCreated();
        $medicationId = $medication->json('data.id');

        $order = $this->postJson('/api/orders', [
            'customer_id' => $customer->json('data.id'),
            'purchase_date' => date('Y-m-d'),
            'medication_ids' => [$medicationId],
        ]);
        $order->assertCreated();
        $orderId = $order->json('data.id');

        $line = $this->postJson('/api/order-items', ['order_id' => $orderId, 'medication_id' => $medicationId]);
        $line->assertCreated();
        $details = $this->getJson('/api/orders/' . $orderId);
        $details->assertOk();
        $details->assertJsonPath('data.medications.0.id', $medicationId);
        $details->assertJsonPath('data.medications.1.pivot.id', $line->json('data.id'));

        $send = $this->postJson('/api/alerts/send', [
            'lot' => 'A-101',
            'order_ids' => [$orderId],
            'body' => 'Please contact the pharmacy.',
        ]);
        $send->assertAccepted()->assertJsonPath('data.queued_customers', 1);
        $this->assertDatabaseHas('jobs', ['queue' => 'email-alerts']);
        $this->assertDatabaseCount('alerts', 0);

        $this->deleteJson('/api/orders/' . $orderId)->assertForbidden();
        $this->postJson('/api/alerts')->assertForbidden();
        $this->getJson('/api/users')->assertForbidden();
    }

    /**
     * Verifica que un cambio de rol surte efecto con el token vigente y después de renovarlo.
     */
    public function test_role_changes_apply_to_issued_and_refreshed_tokens(): void
    {
        $admin = $this->staff('administrador');
        $account = User::create(['username' => 'lector', 'password' => self::PASSWORD]);
        $customer = Customer::create(['name' => 'Comprador', 'email' => 'comprador@example.test']);
        $adminToken = $this->tokenFor($admin);
        $accountToken = $this->tokenFor($account);
        $url = '/api/users/' . $account->id;

        $this->useToken($accountToken);
        $before = $this->getJson('/api/users');
        $before->assertForbidden();
        $before->assertJsonPath('code', 403);

        $this->useToken($adminToken);
        $this->patchJson($url, ['role' => 'administrador'])->assertOk();

        $this->useToken($accountToken);
        $this->getJson('/api/users')->assertOk();
        $refresh = $this->postJson('/api/refresh');
        $refresh->assertOk();
        $refresh->assertJsonPath('data.user.role', 'administrador');
        $this->assertEqualsCanonicalizing(self::ADMIN_PERMISSIONS, $refresh->json('data.permissions'));

        $this->useToken($adminToken);
        $this->patchJson($url, ['role' => 'cliente', 'customer_id' => $customer->id])->assertOk();

        $this->useToken($refresh->json('data.access_token'));
        $after = $this->getJson('/api/users');
        $after->assertForbidden();
        $after->assertJsonPath('success', false);
        $after->assertJsonPath('code', 403);
    }

    /**
     * Comprueba que delegar la gestión de usuarios mantiene protegidas las cuentas administradoras.
     */
    public function test_delegated_user_management_protects_admin_accounts(): void
    {
        $admin = $this->staff('administrador');
        $operator = $this->staff('operador');
        $this->useToken($this->tokenFor($admin));
        $this->putJson('/api/roles/operador/permissions', ['permissions' => ['users.manage']])->assertOk();

        $this->useToken($this->tokenFor($operator));
        $account = $this->postJson('/api/users', [
            'username' => 'lector',
            'password' => self::PASSWORD,
            'role' => 'operador',
        ]);
        $account->assertCreated();
        $accountId = $account->json('data.id');
        $url = '/api/users/' . $accountId;
        $this->patchJson($url, ['username' => 'lector-editado'])->assertOk();

        $this->postJson('/api/users', [
            'username' => 'nuevo-admin',
            'password' => self::PASSWORD,
            'role' => 'administrador',
        ])->assertForbidden();
        $this->patchJson($url, ['role' => 'administrador'])->assertForbidden();
        $this->patchJson('/api/users/' . $admin->id, ['password' => 'otra-clave-de-prueba'])->assertForbidden();
        $this->deleteJson('/api/users/' . $admin->id)->assertForbidden();

        $this->assertDatabaseMissing('users', ['username' => 'nuevo-admin']);
        $this->assertSame('operador', User::findOrFail($accountId)->role);
        $this->login($admin)->assertJsonPath('data.user.role', 'administrador');
    }
}
