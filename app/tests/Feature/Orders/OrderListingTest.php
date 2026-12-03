<?php

namespace Tests\Feature\Orders;

use App\Models\Customer;
use App\Models\Medication;
use App\Models\Order;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrderListingTest extends TestCase
{
    use RefreshDatabase;

    private const COLUMNS = ['Purchase date', 'Customer', 'Email', 'Phone'];

    private const LOT_FILTER = 'lot=LOT-A&start_date=2024-02-28&end_date=2024-02-29';

    private User $reader;

    private Customer $customer;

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
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->reader = User::query()->create([
            'username' => 'operadora',
            'password' => 'clave-de-prueba',
            'role' => 'operador',
        ]);
        $this->customer = Customer::query()->create([
            'name' => 'María, "Luz"',
            'email' => 'maria@example.test',
            'phone' => '5551234',
        ]);
    }

    public function test_default_page_size_order_and_totals_are_stable_across_pages(): void
    {
        $this->actingAs($this->reader, 'api');
        $sameDayIds = [];
        for ($i = 0; $i < 16; $i++) {
            $sameDayIds[] = $this->order('2024-04-02')->id;
        }
        $oldest = $this->order('2024-04-01');
        $expectedIds = [...array_reverse($sameDayIds), $oldest->id];

        $first = $this->getJson('/api/orders')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('pagination.last_page', 2)
            ->assertJsonPath('pagination.per_page', 15)
            ->assertJsonPath('pagination.total', 17);
        $this->assertSame(array_slice($expectedIds, 0, 15), array_column($first->json('data'), 'id'));

        $second = $this->getJson('/api/orders?page=2')
            ->assertOk()
            ->assertJsonPath('pagination.current_page', 2);
        $this->assertSame(array_slice($expectedIds, 15), array_column($second->json('data'), 'id'));

        $this->getJson('/api/orders?page=3')
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('pagination.current_page', 3)
            ->assertJsonPath('pagination.total', 17);

        $this->getJson('/api/orders?page='.PHP_INT_MAX)
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('pagination.current_page', PHP_INT_MAX);

        $this->getJson('/api/orders?per_page=100')
            ->assertOk()
            ->assertJsonCount(17, 'data')
            ->assertJsonPath('pagination.per_page', 100)
            ->assertJsonPath('pagination.last_page', 1);
    }

    public function test_lot_search_lists_each_matching_order_once(): void
    {
        $this->actingAs($this->reader, 'api');
        $expectedIds = $this->createOrdersForLotSearch();

        $list = $this->getJson('/api/orders?'.self::LOT_FILTER)
            ->assertOk()
            ->assertJsonPath('pagination.total', 3);

        $this->assertSame($expectedIds, array_column($list->json('data'), 'id'));

        $this->getJson('/api/orders?'.self::LOT_FILTER.'&per_page=1&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $expectedIds[1])
            ->assertJsonPath('pagination.last_page', 3)
            ->assertJsonPath('pagination.total', 3);
    }

    public function test_csv_exports_all_matches_even_when_the_list_is_paged(): void
    {
        $this->actingAs($this->reader, 'api');
        $this->createOrdersForLotSearch();

        $download = $this->get('/api/orders/export?'.self::LOT_FILTER.'&per_page=1&page=2');
        $rows = $this->csvRows($download);

        $this->assertSame([
            self::COLUMNS,
            ['2024-02-29 23:59:59', 'Luis', 'luis@example.test', ''],
            ['2024-02-29 23:59:59', $this->customer->name, $this->customer->email, $this->customer->phone],
            ['2024-02-28 00:00:00', $this->customer->name, $this->customer->email, $this->customer->phone],
        ], $rows);
    }

    public function test_no_matches_return_an_empty_list_and_a_csv_containing_only_the_headers(): void
    {
        $this->actingAs($this->reader, 'api');
        $this->order(date('Y-m-d'));

        $this->getJson('/api/orders?lot=ausente')
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('pagination.total', 0);

        $download = $this->get('/api/orders/export?lot=ausente');
        $this->assertSame([self::COLUMNS], $this->csvRows($download));
    }

    public function test_customer_medication_count_includes_each_order_line_across_pages(): void
    {
        $account = User::create([
            'username' => 'customer',
            'password' => 'test-password',
            'role' => 'cliente',
            'customer_id' => $this->customer->id,
        ]);
        $this->actingAs($account, 'api');
        $medication = Medication::create(['name' => 'Medication', 'lot_number' => 'LOT']);
        $empty = $this->order('2024-04-03');
        $single = $this->order('2024-04-02', $medication);
        $multiple = $this->order('2024-04-01', $medication);
        $multiple->items()->create(['medication_id' => $medication->id]);

        $this->getJson('/api/orders?per_page=2')
            ->assertOk()
            ->assertJsonPath('pagination.total', 3)
            ->assertJsonPath('pagination.last_page', 2)
            ->assertJsonPath('data.0.id', $empty->id)
            ->assertJsonPath('data.0.medications_count', 0)
            ->assertJsonPath('data.1.id', $single->id)
            ->assertJsonPath('data.1.medications_count', 1);

        $this->getJson('/api/orders?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $multiple->id)
            ->assertJsonPath('data.0.medications_count', 2);
    }

    public function test_customer_lists_exports_and_opens_only_orders_for_the_linked_customer(): void
    {
        $account = User::create([
            'username' => 'customer',
            'password' => 'test-password',
            'role' => 'cliente',
            'customer_id' => $this->customer->id,
        ]);
        $account->assignedRole->permissions()->sync(Permission::query()->pluck('id'));
        $this->actingAs($account, 'api');

        $other = Customer::create(['name' => 'Otra persona', 'email' => 'otra@example.test']);
        $lot = Medication::create(['name' => 'Medicamento', 'lot_number' => 'SHARED']);
        $first = $this->order('2024-04-01', $lot);
        $second = $this->order('2024-04-03', $lot);
        $foreign = $other->orders()->create(['purchase_date' => '2024-04-02']);
        $foreign->items()->create(['medication_id' => $lot->id]);

        $query = '?'.http_build_query([
            'lot' => 'SHARED',
            'start_date' => '2024-04-01',
            'end_date' => '2024-04-03',
            'customer_id' => $other->id,
        ]);

        $this->getJson('/api/orders?per_page=1')
            ->assertOk()
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('pagination.last_page', 2)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('data.0.medications_count', 1);

        $this->getJson('/api/orders?per_page=1&page=2')
            ->assertOk()
            ->assertJsonPath('data.0.id', $first->id);

        $list = $this->getJson('/api/orders'.$query)
            ->assertOk()
            ->assertJsonPath('pagination.total', 2);
        $this->assertSame([$second->id, $first->id], array_column($list->json('data'), 'id'));

        $rows = $this->csvRows($this->get('/api/orders/export'.$query));
        $this->assertSame(self::COLUMNS, array_shift($rows));
        $this->assertSame(['2024-04-03 00:00:00', '2024-04-01 00:00:00'], array_column($rows, 0));
        $this->assertSame([$this->customer->email, $this->customer->email], array_column($rows, 2));

        $this->getJson('/api/orders/'.$first->id)
            ->assertOk()
            ->assertJsonPath('data.customer.id', $this->customer->id)
            ->assertJsonPath('data.medications.0.id', $lot->id);

        $this->getJson('/api/orders/'.$foreign->id.'?customer_id='.$other->id)
            ->assertNotFound();
    }

    public function test_an_unlinked_customer_receives_no_orders_or_csv_records(): void
    {
        $account = User::create(['username' => 'unlinked', 'password' => 'test-password', 'role' => 'cliente']);
        $this->actingAs($account, 'api');
        $order = $this->order('2024-04-01');

        $this->getJson('/api/orders?customer_id='.$this->customer->id)
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('pagination.total', 0);

        $download = $this->get('/api/orders/export');
        $this->assertSame([self::COLUMNS], $this->csvRows($download));

        $this->getJson('/api/orders/'.$order->id)->assertNotFound();
    }

    public function test_csv_exports_formula_like_names_and_international_phones_as_text(): void
    {
        $this->actingAs($this->reader, 'api');
        $this->customer->update(['name' => '=2+3', 'phone' => '+12025550123']);
        $this->order('2024-04-02');

        $rows = $this->csvRows($this->get('/api/orders/export'));
        $this->assertCount(2, $rows);
        foreach ([1 => $this->customer->name, 3 => $this->customer->phone] as $column => $original) {
            $this->assertStringContainsString($original, $rows[1][$column]);
            $this->assertDoesNotMatchRegularExpression('/^\s*[=+@-]/u', $rows[1][$column]);
        }
    }

    #[DataProvider('invalidFilters')]
    public function test_both_endpoints_reject_invalid_query_parameters(string $query, string $field): void
    {
        $this->actingAs($this->reader, 'api');
        foreach (['/api/orders', '/api/orders/export'] as $endpoint) {
            $this->getJson($endpoint.'?'.$query)
                ->assertUnprocessable()
                ->assertJsonValidationErrors($field);
        }
    }

    public static function invalidFilters(): array
    {
        return [
            'page below one' => ['page=0', 'page'],
            'fractional page' => ['page=1.5', 'page'],
            'page size below one' => ['per_page=0', 'per_page'],
            'page size over limit' => ['per_page=101', 'per_page'],
            'dates without lot' => ['start_date=2024-02-28', 'lot'],
            'invalid date' => ['lot=A&start_date=2024-02-30', 'start_date'],
            'inverted dates' => ['lot=A&start_date=2024-03-01&end_date=2024-02-29', 'end_date'],
        ];
    }

    public function test_export_format_is_validated_only_for_downloads(): void
    {
        $this->actingAs($this->reader, 'api');

        foreach (['html', 'pdf'] as $format) {
            $this->getJson('/api/orders/export?format='.$format)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('format');
        }

        $this->getJson('/api/orders?format=pdf')
            ->assertOk()
            ->assertJsonPath('data', []);

        $download = $this->get('/api/orders/export?format=csv');
        $this->assertSame([self::COLUMNS], $this->csvRows($download));
    }

    public function test_listing_and_downloads_require_authentication_and_read_permission(): void
    {
        $paths = ['/api/orders', '/api/orders/export', '/api/orders/export?format=csv'];
        foreach ($paths as $path) {
            $this->get($path)->assertUnauthorized();
        }

        $this->reader->assignedRole->permissions()->detach();
        $this->actingAs($this->reader, 'api');

        foreach ($paths as $path) {
            $this->get($path)->assertForbidden();
        }
    }

    private function order(string $purchaseDate, ?Medication $medication = null): Order
    {
        $order = $this->customer->orders()->create(['purchase_date' => $purchaseDate]);
        if ($medication) {
            $order->items()->create(['medication_id' => $medication->id]);
        }

        return $order;
    }

    private function createOrdersForLotSearch(): array
    {
        $aspirin = Medication::create(['name' => 'Aspirin', 'lot_number' => 'LOT-A']);
        $ibuprofen = Medication::create(['name' => 'Ibuprofen', 'lot_number' => 'LOT-A']);
        $otherLot = Medication::create(['name' => 'Paracetamol', 'lot_number' => 'LOT-B']);
        $luis = Customer::create(['name' => 'Luis', 'email' => 'luis@example.test']);

        $first = $this->order('2024-02-28 00:00:00', $aspirin);
        $second = $this->order('2024-02-29 23:59:59', $aspirin);
        $third = $luis->orders()->create(['purchase_date' => '2024-02-29 23:59:59']);
        $third->items()->createMany([
            ['medication_id' => $aspirin->id],
            ['medication_id' => $ibuprofen->id],
        ]);

        $this->order('2024-02-27 23:59:59', $aspirin);
        $this->order('2024-03-01 00:00:00', $aspirin);
        $this->order('2024-02-29 12:00:00', $otherLot);

        return [$third->id, $second->id, $first->id];
    }

    private function csvRows(TestResponse $response): array
    {
        $response->assertOk()
            ->assertDownload('orders.csv');
        $this->assertStringStartsWith('text/csv', $response->headers->get('Content-Type'));

        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);

        $stream = fopen('php://memory', 'w+');
        fwrite($stream, substr($csv, 3));
        rewind($stream);

        $rows = [];
        while (($row = fgetcsv($stream, separator: ',', escape: '')) !== false) {
            $rows[] = $row;
        }
        fclose($stream);

        return $rows;
    }
}
