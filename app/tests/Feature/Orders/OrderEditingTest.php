<?php

namespace Tests\Feature\Orders;

use App\Models\Customer;
use App\Models\Medication;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Comprueba permisos, coherencia e historial al modificar los medicamentos de un pedido.
 */
class OrderEditingTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Medication $first;

    private Medication $second;

    private User $admin;

    /**
     * Configura la base en memoria para cada escenario de edición.
     */
    protected function beforeRefreshingDatabase(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'app.key' => 'base64:' . base64_encode(random_bytes(32)),
        ]);
    }

    /**
     * Prepara una cuenta administradora, un cliente y dos medicamentos de lotes distintos.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'username' => 'admin',
            'password' => 'test-password',
            'role' => 'administrador',
        ]);
        $this->actingAs($this->admin, 'api');

        $this->customer = Customer::create(['name' => 'Buyer', 'email' => 'buyer@example.test']);
        $this->first = Medication::create(['name' => 'First medication', 'lot_number' => 'LOT-A']);
        $this->second = Medication::create(['name' => 'Second medication', 'lot_number' => 'LOT-B']);
    }

    /**
     * Comprueba que el operador puede modificar una línea y agregar otra al mismo pedido.
     */
    public function test_operator_can_edit_and_add_lines(): void
    {
        $operator = User::create(['username' => 'operator', 'password' => 'test-password', 'role' => 'operador']);
        $this->actingAs($operator, 'api');
        $order = $this->orderWith($this->first, $this->first);
        [$changed, $untouched] = $order->items()->orderBy('id')->pluck('id')->all();
        $url = '/api/orders/' . $order->id;

        $this->patchJson($url, [
            'purchase_date' => '2024-04-02 15:00:00',
            'items' => [
                ['id' => $changed, 'medication_id' => $this->second->id],
                ['medication_id' => $this->second->id],
            ],
        ])->assertOk();

        $detail = $this->getJson($url)
            ->assertOk()
            ->assertJsonCount(3, 'data.medications')
            ->assertJsonPath('data.medications.0.id', $this->second->id)
            ->assertJsonPath('data.medications.0.pivot.id', $changed)
            ->assertJsonPath('data.medications.1.id', $this->first->id)
            ->assertJsonPath('data.medications.1.pivot.id', $untouched)
            ->assertJsonPath('data.medications.2.id', $this->second->id);

        $newLine = $detail->json('data.medications.2.pivot.id');
        $this->assertIsInt($newLine);
        $this->assertNotContains($newLine, [$changed, $untouched]);
        $this->assertSame('2024-04-02', $order->fresh()->purchase_date->toDateString());
    }

    /**
     * Comprueba que intentar una eliminación sin permiso revierte el resto de los cambios solicitados.
     */
    public function test_forbidden_deletion_leaves_the_order_unchanged(): void
    {
        $operator = User::create(['username' => 'operator', 'password' => 'test-password', 'role' => 'operador']);
        $this->actingAs($operator, 'api');
        $order = $this->orderWith($this->first, $this->first);
        [$changed, $removed] = $order->items()->orderBy('id')->pluck('id')->all();

        $this->patchJson('/api/orders/' . $order->id, [
            'purchase_date' => '2024-04-02',
            'items' => [
                ['id' => $changed, 'medication_id' => $this->second->id],
                ['medication_id' => $this->second->id],
            ],
            'removed_item_ids' => [$removed],
        ])->assertForbidden();

        $this->assertDatabaseHas('order_items', ['id' => $changed, 'medication_id' => $this->first->id]);
        $this->assertDatabaseHas('order_items', ['id' => $removed, 'medication_id' => $this->first->id]);
        $this->assertSame(2, $order->items()->count());
        $this->assertSame('2024-04-01', $order->fresh()->purchase_date->toDateString());
    }

    /**
     * Verifica que agregar y editar líneas exige permiso de escritura.
     */
    public function test_adding_or_editing_lines_requires_write_permission(): void
    {
        $operator = User::create(['username' => 'operator', 'password' => 'test-password', 'role' => 'operador']);
        $writeId = $operator->assignedRole->permissions()
            ->where('name', 'operations.write')
            ->value('permissions.id');
        $operator->assignedRole->permissions()->detach($writeId);
        $this->actingAs($operator, 'api');
        $order = $this->orderWith($this->first);
        $line = $order->items()->firstOrFail();
        $url = '/api/orders/' . $order->id;

        $this->patchJson($url, [
            'items' => [['id' => $line->id, 'medication_id' => $this->second->id]],
        ])->assertForbidden();

        $this->patchJson($url, [
            'items' => [['medication_id' => $this->second->id]],
        ])->assertForbidden();

        $this->assertSame(1, $order->items()->count());
        $this->assertSame($this->first->id, $line->fresh()->medication_id);
    }

    /**
     * Comprueba que una referencia a una línea inválida conserva el pedido y sus medicamentos.
     */
    public function test_invalid_line_ids_leave_orders_unchanged(): void
    {
        $order = $this->orderWith($this->first, $this->second);
        $other = $this->orderWith($this->first);
        $line = $order->items()->firstOrFail();
        $foreign = $other->items()->firstOrFail();
        $edit = ['id' => $line->id, 'medication_id' => $this->second->id];
        $invalid = [
            ['items' => [$edit, ['id' => $foreign->id, 'medication_id' => $this->second->id]]],
            ['items' => [$edit], 'removed_item_ids' => [$foreign->id]],
            ['items' => [$edit, $edit]],
            ['removed_item_ids' => [$line->id, $line->id]],
            ['items' => [$edit], 'removed_item_ids' => [$line->id]],
        ];

        foreach ($invalid as $changes) {
            $this->patchJson('/api/orders/' . $order->id, ['purchase_date' => '2024-04-03', ...$changes])
                ->assertUnprocessable();

            $this->assertSame('2024-04-01', $order->fresh()->purchase_date->toDateString());
            $this->assertSame($this->first->id, $line->fresh()->medication_id);
            $this->assertSame($this->first->id, $foreign->fresh()->medication_id);
            $this->assertDatabaseCount('order_items', 3);
        }
    }

    /**
     * Verifica que eliminar o trasladar la última línea de un pedido está prohibido.
     */
    public function test_last_line_cannot_be_removed_or_moved(): void
    {
        $order = $this->orderWith($this->first);
        $other = $this->orderWith($this->second);
        $line = $order->items()->firstOrFail();
        $url = '/api/orders/' . $order->id;
        $itemUrl = '/api/order-items/' . $line->id;

        $this->patchJson($url, ['removed_item_ids' => [$line->id]])->assertConflict();
        $this->deleteJson($itemUrl)->assertConflict();
        $this->patchJson($itemUrl, ['order_id' => $other->id])->assertConflict();

        $this->assertDatabaseHas('order_items', ['id' => $line->id, 'order_id' => $order->id]);
    }

    /**
     * Comprueba que una línea adicional se puede trasladar a otro pedido y eliminar.
     */
    public function test_extra_lines_can_be_moved_and_deleted(): void
    {
        $order = $this->orderWith($this->first);
        $other = $this->orderWith($this->second);

        $created = $this->postJson('/api/order-items', [
            'order_id' => $order->id,
            'medication_id' => $this->first->id,
        ])->assertCreated();
        $extra = $created->json('data.id');
        $itemUrl = '/api/order-items/' . $extra;

        $this->patchJson($itemUrl, ['order_id' => $other->id])->assertOk();
        $this->assertDatabaseHas('order_items', ['id' => $extra, 'order_id' => $other->id]);

        $this->deleteJson($itemUrl)->assertOk();

        $this->assertSame(1, $order->items()->count());
        $this->assertSame(1, $other->items()->count());
    }

    /**
     * Verifica que el último medicamento se puede cambiar o reemplazar si el pedido conserva una línea.
     */
    public function test_last_line_can_be_edited_or_replaced(): void
    {
        $order = $this->orderWith($this->first);
        $line = $order->items()->firstOrFail();

        $this->patchJson('/api/order-items/' . $line->id, ['medication_id' => $this->second->id])->assertOk();
        $this->assertSame($this->second->id, $line->fresh()->medication_id);

        $this->patchJson('/api/orders/' . $order->id, [
            'removed_item_ids' => [$line->id],
            'items' => [['medication_id' => $this->second->id]],
        ])->assertOk();

        $this->assertDatabaseMissing('order_items', ['id' => $line->id]);
        $this->assertSame([$this->second->id], $order->items()->pluck('medication_id')->all());
    }

    /**
     * Comprueba que eliminar un pedido elimina sus líneas y conserva las de otros pedidos.
     */
    public function test_deleting_an_order_removes_only_its_lines(): void
    {
        $order = $this->orderWith($this->first);
        $other = $this->orderWith($this->second);

        $this->deleteJson('/api/orders/' . $order->id)->assertOk();

        $this->assertDatabaseMissing('orders', ['id' => $order->id]);
        $this->assertDatabaseMissing('order_items', ['order_id' => $order->id]);
        $this->assertSame(1, $other->items()->count());
    }

    /**
     * Comprueba que corregir un pedido vacío exige incluir al menos un medicamento.
     */
    public function test_editing_an_empty_order_requires_a_medication(): void
    {
        $order = $this->orderWith();
        $url = '/api/orders/' . $order->id;

        $this->patchJson($url, ['purchase_date' => '2024-05-02'])->assertConflict();
        $this->assertSame('2024-04-01', $order->fresh()->purchase_date->toDateString());

        $this->patchJson($url, [
            'purchase_date' => '2024-05-02',
            'items' => [['medication_id' => $this->first->id]],
        ])->assertOk();

        $this->getJson($url)
            ->assertOk()
            ->assertJsonCount(1, 'data.medications')
            ->assertJsonPath('data.medications.0.id', $this->first->id);
    }

    /**
     * Comprueba que una alerta registrada obliga a conservar su medicamento en el pedido.
     */
    public function test_alerted_medication_must_stay_on_the_order(): void
    {
        $order = $this->orderWith($this->first, $this->first, $this->second);
        [$one, $two] = $order->items()->orderBy('id')->pluck('id')->all();
        $order->alerts()->create([
            'user_id' => $this->admin->id,
            'customer_id' => $this->customer->id,
            'medication_id' => $this->first->id,
            'sent_at' => '2024-04-02',
        ]);
        $url = '/api/orders/' . $order->id;

        $this->patchJson($url, [
            'items' => [['id' => $one, 'medication_id' => $this->second->id]],
            'removed_item_ids' => [$two],
        ])->assertConflict();
        $this->assertSame(2, $order->items()->where('medication_id', $this->first->id)->count());

        $this->patchJson($url, ['removed_item_ids' => [$one]])->assertOk();
        $this->patchJson($url, ['removed_item_ids' => [$two]])->assertConflict();
        $this->deleteJson('/api/order-items/' . $two)->assertConflict();
        $this->deleteJson($url)->assertConflict();

        $this->assertSame(1, $order->items()->where('medication_id', $this->first->id)->count());
        $this->assertSame(1, $order->alerts()->count());
    }

    /**
     * Prepara un pedido del cliente con una línea por cada medicamento recibido.
     *
     * @param Medication ...$medications Medicamentos que se agregan en el orden indicado.
     *
     * @return Order Pedido con sus medicamentos registrados.
     */
    private function orderWith(Medication ...$medications): Order
    {
        $order = $this->customer->orders()->create(['purchase_date' => '2024-04-01']);
        foreach ($medications as $medication) {
            $order->items()->create(['medication_id' => $medication->id]);
        }

        return $order;
    }
}
