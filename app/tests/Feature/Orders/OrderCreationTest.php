<?php

namespace Tests\Feature\Orders;

use App\Models\Customer;
use App\Models\Medication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Comprueba la creación de pedidos con uno o más medicamentos y la integridad de sus líneas.
 */
class OrderCreationTest extends TestCase
{
    use RefreshDatabase;

    private array $orderData;

    private Medication $aspirin;

    private Medication $ibuprofen;

    /**
     * Prepara SQLite en memoria para probar la creación del pedido y sus líneas.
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
     * Autentica un operador y crea un cliente y dos medicamentos para armar pedidos.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $operator = User::create([
            'username' => 'operator',
            'password' => 'test-password',
            'role' => 'operador',
        ]);
        $this->actingAs($operator, 'api');

        $customer = Customer::create(['name' => 'Alex Rivera', 'email' => 'alex@example.test']);
        $this->orderData = ['customer_id' => $customer->id, 'purchase_date' => '2024-04-01 10:00:00'];
        $this->aspirin = Medication::create(['name' => 'Aspirin', 'lot_number' => 'ASP-104']);
        $this->ibuprofen = Medication::create(['name' => 'Ibuprofen', 'lot_number' => 'IBU-205']);
    }

    /**
     * Comprueba que cada unidad del mismo medicamento se conserva como una línea independiente.
     */
    public function test_repeated_medications_get_separate_lines(): void
    {
        $medicationIds = [$this->aspirin->id, $this->ibuprofen->id, $this->aspirin->id];

        $orderId = $this->postJson('/api/orders', [...$this->orderData, 'medication_ids' => $medicationIds])
            ->assertCreated()
            ->json('data.id');

        $lines = DB::table('order_items')->where('order_id', $orderId)->orderBy('id')->get();
        $this->assertSame($medicationIds, $lines->pluck('medication_id')->all());

        $detail = $this->getJson("/api/orders/$orderId")
            ->assertOk()
            ->assertJsonCount(3, 'data.medications');

        foreach ($lines as $index => $line) {
            $detail->assertJsonPath("data.medications.$index.id", $line->medication_id);
            $detail->assertJsonPath("data.medications.$index.pivot.id", $line->id);
        }
    }

    /**
     * Comprueba que buscar cualquiera de dos lotes devuelve el pedido una sola vez.
     */
    public function test_either_lot_finds_the_order_once(): void
    {
        $response = $this->postJson('/api/orders', [
            ...$this->orderData,
            'medication_ids' => [$this->aspirin->id, $this->ibuprofen->id, $this->aspirin->id],
        ])->assertCreated();
        $orderId = $response->json('data.id');

        foreach (['ASP-104', 'IBU-205'] as $lot) {
            $this->getJson("/api/orders?lot=$lot&start_date=2024-04-01&end_date=2024-04-01")
                ->assertOk()
                ->assertJsonPath('pagination.total', 1)
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $orderId);
        }
    }

    /**
     * Comprueba que la API exige una lista consecutiva de identificadores de medicamentos.
     */
    public function test_medication_ids_must_be_a_list(): void
    {
        $this->assertInvalidOrder(['medication_ids' => 'Aspirin'], 'medication_ids');
        $this->assertInvalidOrder(['medication_ids' => ['aspirin' => $this->aspirin->id]], 'medication_ids');
    }

    /**
     * Comprueba que cada entrada de la lista identifica un medicamento existente.
     */
    public function test_each_line_needs_a_valid_medication_id(): void
    {
        $this->assertInvalidOrder(['medication_ids' => [$this->aspirin->id, 9999]], 'medication_ids.1');
        $this->assertInvalidOrder([
            'medication_ids' => [$this->aspirin->id, ['medication_id' => $this->ibuprofen->id]],
        ], 'medication_ids.1');
    }

    /**
     * Verifica que la creación de un pedido exige por lo menos un medicamento.
     */
    public function test_an_order_needs_at_least_one_medication(): void
    {
        $this->assertInvalidOrder([], 'medication_ids');
        $this->assertInvalidOrder(['medication_ids' => []], 'medication_ids');
    }

    /**
     * Simula un fallo en la segunda línea y comprueba que se revierten el pedido y la primera línea.
     */
    public function test_a_failed_second_line_rolls_back_the_order(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER reject_second_line BEFORE INSERT ON order_items
            WHEN EXISTS (SELECT 1 FROM order_items WHERE order_id = NEW.order_id)
            BEGIN
                SELECT RAISE(ABORT, 'Simulated failure on second line');
            END;
            SQL);

        $this->postJson('/api/orders', [
            ...$this->orderData,
            'medication_ids' => [$this->aspirin->id, $this->ibuprofen->id],
        ])->assertConflict();

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);

        $this->postJson('/api/orders', [...$this->orderData, 'medication_ids' => [$this->aspirin->id]])
            ->assertCreated();

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);
    }

    /**
     * Comprueba el campo rechazado y que la petición no deja pedidos ni líneas en la base.
     *
     * @param array<string, mixed> $input Campos que reemplazan los de un pedido válido.
     * @param string $field Campo que debe figurar entre los errores de validación.
     *
     * @return void
     */
    private function assertInvalidOrder(array $input, string $field): void
    {
        $this->postJson('/api/orders', [...$this->orderData, ...$input])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
    }
}
