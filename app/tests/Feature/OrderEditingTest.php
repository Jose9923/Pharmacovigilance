<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Medication;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderEditingTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Medication $first;

    private Medication $second;

    private User $admin;

    protected function beforeRefreshingDatabase(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['username' => 'admin', 'password' => 'test-password', 'role' => 'administrador']);
        $this->actingAs($this->admin, 'api');
        $this->customer = Customer::create(['name' => 'Buyer', 'email' => 'buyer@example.test']);
        $this->first = Medication::create(['name' => 'First medication', 'lot_number' => 'LOT-A']);
        $this->second = Medication::create(['name' => 'Second medication', 'lot_number' => 'LOT-B']);
    }

    public function test_operator_can_change_and_add_lines_but_cannot_delete_a_persisted_line(): void
    {
        $operator = User::create(['username' => 'operator', 'password' => 'test-password', 'role' => 'operador']);
        $this->actingAs($operator, 'api');
        $order = $this->orderWith($this->first, $this->first);
        [$changed, $untouched] = $order->items()->orderBy('id')->pluck('id')->all();
        $url = '/api/orders/'.$order->id;
        $changes = [
            'purchase_date' => '2024-04-02 15:00:00',
            'items' => [
                ['id' => $changed, 'medication_id' => $this->second->id],
                ['medication_id' => $this->second->id],
            ],
        ];

        $this->patchJson($url, [...$changes, 'removed_item_ids' => [$untouched]])->assertForbidden();
        $this->assertSame([$this->first->id, $this->first->id], $order->items()->orderBy('id')->pluck('medication_id')->all());
        $this->assertSame('2024-04-01', $order->fresh()->purchase_date->toDateString());

        $this->patchJson($url, $changes)->assertOk();
        $lines = $this->getJson($url)->assertOk()->assertJsonCount(3, 'data.medications')->json('data.medications');
        $this->assertSame([$this->second->id, $this->first->id, $this->second->id], array_column($lines, 'id'));
        $lineIds = array_column(array_column($lines, 'pivot'), 'id');
        $this->assertSame([$changed, $untouched], array_slice($lineIds, 0, 2));
        $this->assertCount(3, array_unique($lineIds));
        $this->assertSame('2024-04-02', $order->fresh()->purchase_date->toDateString());

        $writeId = $operator->assignedRole->permissions()->where('name', 'operations.write')->value('permissions.id');
        $operator->assignedRole->permissions()->detach($writeId);
        $this->patchJson($url, ['items' => [['id' => $changed, 'medication_id' => $this->first->id]]])->assertForbidden();
        $this->patchJson($url, ['items' => [['medication_id' => $this->first->id]]])->assertForbidden();
        $this->assertSame(3, $order->items()->count());
    }

    public function test_foreign_or_repeated_line_ids_leave_both_orders_and_the_header_unchanged(): void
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
            $this->patchJson('/api/orders/'.$order->id, ['purchase_date' => '2024-04-03', ...$changes])
                ->assertUnprocessable();
            $this->assertSame('2024-04-01', $order->fresh()->purchase_date->toDateString());
            $this->assertSame($this->first->id, $line->fresh()->medication_id);
            $this->assertSame($this->first->id, $foreign->fresh()->medication_id);
            $this->assertDatabaseCount('order_items', 3);
        }
    }

    public function test_last_line_cannot_be_removed_or_moved_but_can_be_replaced_in_the_same_request(): void
    {
        $order = $this->orderWith($this->first);
        $other = $this->orderWith($this->second);
        $line = $order->items()->firstOrFail();
        $url = '/api/orders/'.$order->id;
        $itemUrl = '/api/order-items/'.$line->id;

        $this->patchJson($url, ['removed_item_ids' => [$line->id]])->assertConflict();
        $this->deleteJson($itemUrl)->assertConflict();
        $this->patchJson($itemUrl, ['order_id' => $other->id])->assertConflict();
        $this->assertDatabaseHas('order_items', ['id' => $line->id, 'order_id' => $order->id]);
        $this->patchJson($itemUrl, ['medication_id' => $this->second->id])->assertOk();
        $extra = $this->postJson('/api/order-items', ['order_id' => $order->id, 'medication_id' => $this->first->id])
            ->assertCreated()->json('data.id');
        $this->patchJson('/api/order-items/'.$extra, ['order_id' => $other->id])->assertOk();
        $this->assertDatabaseHas('order_items', ['id' => $extra, 'order_id' => $other->id]);
        $this->deleteJson('/api/order-items/'.$extra)->assertOk();

        $this->patchJson($url, [
            'removed_item_ids' => [$line->id], 'items' => [['medication_id' => $this->second->id]],
        ])->assertOk();
        $this->assertDatabaseMissing('order_items', ['id' => $line->id]);
        $this->assertSame([$this->second->id], $order->items()->pluck('medication_id')->all());
        $this->deleteJson($url)->assertOk();
        $this->assertDatabaseMissing('orders', ['id' => $order->id]);
        $this->assertDatabaseMissing('order_items', ['order_id' => $order->id]);
        $this->assertSame(1, $other->items()->count());
    }

    public function test_a_legacy_empty_order_can_be_edited_when_a_medication_is_added(): void
    {
        $order = $this->orderWith();
        $url = '/api/orders/'.$order->id;
        $this->patchJson($url, ['purchase_date' => '2024-05-02'])->assertConflict();
        $this->assertSame('2024-04-01', $order->fresh()->purchase_date->toDateString());
        $this->patchJson($url, [
            'purchase_date' => '2024-05-02', 'items' => [['medication_id' => $this->first->id]],
        ])->assertOk();
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data.medications')->assertJsonPath('data.medications.0.id', $this->first->id);
    }

    public function test_an_alerted_medication_must_remain_on_the_order_after_all_line_changes(): void
    {
        $order = $this->orderWith($this->first, $this->first, $this->second);
        [$one, $two] = $order->items()->orderBy('id')->pluck('id')->all();
        $order->alerts()->create([
            'user_id' => $this->admin->id, 'customer_id' => $this->customer->id,
            'medication_id' => $this->first->id, 'sent_at' => '2024-04-02',
        ]);
        $url = '/api/orders/'.$order->id;
        $this->patchJson($url, [
            'items' => [['id' => $one, 'medication_id' => $this->second->id]], 'removed_item_ids' => [$two],
        ])->assertConflict();
        $this->assertSame(2, $order->items()->where('medication_id', $this->first->id)->count());
        $this->patchJson($url, ['removed_item_ids' => [$one]])->assertOk();
        $this->patchJson($url, ['removed_item_ids' => [$two]])->assertConflict();
        $this->deleteJson('/api/order-items/'.$two)->assertConflict();
        $this->deleteJson($url)->assertConflict();
        $this->assertSame(1, $order->items()->where('medication_id', $this->first->id)->count());
        $this->assertSame(1, $order->alerts()->count());
    }

    private function orderWith(Medication ...$medications): Order
    {
        $order = $this->customer->orders()->create(['purchase_date' => '2024-04-01']);
        foreach ($medications as $medication) {
            $order->items()->create(['medication_id' => $medication->id]);
        }

        return $order;
    }
}
