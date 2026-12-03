<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Medication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrderCreationTest extends TestCase
{
    use RefreshDatabase;

    private array $order;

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
        $operator = User::create(['username' => 'operator', 'password' => 'test-password', 'role' => 'operador']);
        $this->actingAs($operator, 'api');
        $customer = Customer::create(['name' => 'Customer', 'email' => 'buyer@example.test']);
        $this->order = ['customer_id' => $customer->id, 'purchase_date' => '2024-04-01 10:00:00'];
    }

    public function test_operator_creates_separate_lines_for_each_medication_and_the_order_is_searchable_by_lot(): void
    {
        $first = Medication::create(['name' => 'First medication', 'lot_number' => 'LOT-A']);
        $second = Medication::create(['name' => 'Second medication', 'lot_number' => 'LOT-B']);
        $ids = [$first->id, $second->id, $first->id];
        $id = $this->postJson('/api/orders', [...$this->order, 'medication_ids' => $ids])
            ->assertCreated()->json('data.id');

        $medications = $this->getJson('/api/orders/'.$id)->assertOk()->assertJsonCount(3, 'data.medications')
            ->json('data.medications');
        $this->assertSame($ids, array_column($medications, 'id'));
        $lineIds = array_column(array_column($medications, 'pivot'), 'id');
        $this->assertCount(3, array_unique($lineIds));
        foreach ($lineIds as $index => $lineId) {
            $this->assertDatabaseHas('order_items', ['id' => $lineId, 'order_id' => $id, 'medication_id' => $ids[$index]]);
        }

        foreach ([$first->lot_number, $second->lot_number] as $lot) {
            $this->getJson('/api/orders?lot='.$lot.'&start_date=2024-04-01&end_date=2024-04-01')->assertOk()
                ->assertJsonPath('pagination.total', 1)->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
        }
    }

    public function test_invalid_medication_ids_do_not_leave_an_order_or_any_lines(): void
    {
        $valid = Medication::create(['name' => 'Medication', 'lot_number' => 'LOT-A']);
        $invalidLists = [
            ['not-a-list', 'medication_ids'],
            [['first' => $valid->id], 'medication_ids'],
            [[$valid->id, $valid->id + 100], 'medication_ids.1'],
            [[$valid->id, ['medication_id' => $valid->id]], 'medication_ids.1'],
        ];

        foreach ($invalidLists as [$invalid, $field]) {
            $this->postJson('/api/orders', [...$this->order, 'medication_ids' => $invalid])
                ->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->assertDatabaseCount('orders', 0);
            $this->assertDatabaseCount('order_items', 0);
        }
    }

    public function test_creation_requires_at_least_one_medication(): void
    {
        $this->postJson('/api/orders', $this->order)->assertUnprocessable()->assertJsonValidationErrors('medication_ids');
        $this->postJson('/api/orders', [...$this->order, 'medication_ids' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('medication_ids');
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
    }

    public function test_database_failure_on_the_second_line_rolls_back_the_order_and_first_line(): void
    {
        $medication = Medication::create(['name' => 'Medication', 'lot_number' => 'LOT-A']);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER reject_second_line BEFORE INSERT ON order_items
            WHEN EXISTS (SELECT 1 FROM order_items WHERE order_id = NEW.order_id)
            BEGIN
                SELECT RAISE(ABORT, 'Simulated failure on second line');
            END;
            SQL);

        $this->postJson('/api/orders', [...$this->order, 'medication_ids' => [$medication->id, $medication->id]])
            ->assertConflict();
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->postJson('/api/orders', [...$this->order, 'medication_ids' => [$medication->id]])->assertCreated();
        $this->assertDatabaseCount('order_items', 1);
    }
}
