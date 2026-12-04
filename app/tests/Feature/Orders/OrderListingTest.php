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

/**
 * Comprueba los filtros, la paginación, el CSV y el alcance de las consultas de pedidos.
 */
class OrderListingTest extends TestCase
{
    use RefreshDatabase;

    private const COLUMNS = ['Purchase date', 'Customer', 'Email', 'Phone'];

    private const LOT_FILTER = 'lot=LOT-A&start_date=2024-02-28&end_date=2024-02-29';

    private User $reader;

    private Customer $customer;

    /**
     * Prepara la base en memoria y las claves necesarias para probar las consultas autenticadas.
     */
    protected function beforeRefreshingDatabase(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'app.key' => 'base64:' . base64_encode(random_bytes(32)),
            'jwt.secret' => bin2hex(random_bytes(32)),
            'jwt.algo' => 'HS256',
            'cache.default' => 'array',
        ]);
    }

    /**
     * Crea una operadora de lectura y una cliente con caracteres especiales en el nombre.
     */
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

    /**
     * Comprueba que el listado conserva el orden, el total y el tamaño predeterminado entre páginas.
     */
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

        $this->getJson('/api/orders?page=' . PHP_INT_MAX)
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('pagination.current_page', PHP_INT_MAX);

        $this->getJson('/api/orders?per_page=100')
            ->assertOk()
            ->assertJsonCount(17, 'data')
            ->assertJsonPath('pagination.per_page', 100)
            ->assertJsonPath('pagination.last_page', 1);
    }

    /**
     * Verifica que el personal autorizado puede consultar los lotes comprados antes de filtrar los pedidos.
     */
    public function test_staff_with_alert_permission_can_choose_purchased_lots_without_a_search(): void
    {
        $this->actingAs($this->reader, 'api');
        $firstMedication = Medication::create(['name' => 'First medication', 'lot_number' => '0007']);
        $secondMedication = Medication::create(['name' => 'Second medication', 'lot_number' => '7']);
        $older = $this->order('2024-04-01', $secondMedication);
        $newer = $this->order('2024-04-02', $firstMedication);
        $newer->medications()->attach($secondMedication->id);
        $newer->medications()->attach($firstMedication->id);

        $this->getJson('/api/orders')
            ->assertOk()
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.0.lot_numbers', ['0007', '7'])
            ->assertJsonCount(3, 'data.0.medications')
            ->assertJsonPath('data.0.medications.0.name', $firstMedication->name)
            ->assertJsonPath('data.0.medications.0.lot_number', '0007')
            ->assertJsonPath('data.0.medications.1.lot_number', '7')
            ->assertJsonPath('data.1.id', $older->id)
            ->assertJsonCount(1, 'data.1.medications')
            ->assertJsonPath('data.1.medications.0.lot_number', '7');

        $this->reader->assignedRole->permissions()->detach(Permission::where('name', 'alerts.send')->firstOrFail()->id);

        $this->getJson('/api/orders')
            ->assertOk()
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('data.0.lot_numbers', ['0007', '7'])
            ->assertJsonPath('data.1.lot_numbers', ['7'])
            ->assertJsonMissingPath('data.0.medications')
            ->assertJsonMissingPath('data.1.medications');
    }

    /**
     * Comprueba que el filtro por lote devuelve cada pedido una sola vez aunque coincidan varias líneas.
     */
    public function test_lot_search_lists_each_matching_order_once(): void
    {
        $this->actingAs($this->reader, 'api');
        $expectedIds = $this->createOrdersForLotSearch();

        $list = $this->getJson('/api/orders?' . self::LOT_FILTER)
            ->assertOk()
            ->assertJsonPath('pagination.total', 3);

        $this->assertSame($expectedIds, array_column($list->json('data'), 'id'));

        $this->getJson('/api/orders?' . self::LOT_FILTER . '&per_page=1&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $expectedIds[1])
            ->assertJsonPath('pagination.last_page', 3)
            ->assertJsonPath('pagination.total', 3);
    }

    /**
     * Comprueba que el CSV incluye todas las coincidencias sin limitarse a la página solicitada.
     */
    public function test_csv_exports_all_matches_even_when_the_list_is_paged(): void
    {
        $this->actingAs($this->reader, 'api');
        $this->createOrdersForLotSearch();

        $download = $this->get('/api/orders/export?' . self::LOT_FILTER . '&per_page=1&page=2');
        $rows = $this->csvRows($download);

        $this->assertSame([
            self::COLUMNS,
            ['2024-02-29 23:59:59', 'Luis', 'luis@example.test', ''],
            ['2024-02-29 23:59:59', $this->customer->name, $this->customer->email, $this->customer->phone],
            ['2024-02-28 00:00:00', $this->customer->name, $this->customer->email, $this->customer->phone],
        ], $rows);
    }

    /**
     * Verifica que filtrar por varios lotes y fechas devuelve una sola fila por compra coincidente.
     */
    public function test_lot_list_searches_return_each_purchase_once_within_the_selected_dates(): void
    {
        $this->actingAs($this->reader, 'api');
        $first = Medication::create(['name' => 'First', 'lot_number' => '0007']);
        $second = Medication::create(['name' => 'Second', 'lot_number' => 'LOT-B']);
        $unselected = Medication::create(['name' => 'Unselected', 'lot_number' => '7']);
        $olderMedication = Medication::create(['name' => 'Older', 'lot_number' => '0007']);

        $both = $this->order('2024-04-03 23:59:59', $first);
        $both->medications()->attach($second);
        $both->medications()->attach($unselected);
        $secondOnly = $this->order('2024-04-02', $second);
        $firstOnly = $this->order('2024-04-01', $first);
        $this->order('2024-04-01', $unselected);
        $this->order('2024-03-31 23:59:59', $olderMedication);
        $this->order('2024-04-04', $second);

        $dates = '&start_date=2024-04-01&end_date=2024-04-03';
        $query = '?lots[]=0007&lots[]=LOT-B' . $dates;
        $orders = $this->getJson('/api/orders' . $query)
            ->assertOk()
            ->assertJsonPath('data.0.lot_numbers', ['0007', 'LOT-B', '7'])
            ->assertJsonPath('pagination.total', 3);
        $this->assertSame([$both->id, $secondOnly->id, $firstOnly->id], array_column($orders->json('data'), 'id'));

        $medications = $this->getJson('/api/medications/search' . $query)->assertOk();
        $this->assertSame([$first->id, $second->id], array_column($medications->json('data'), 'id'));
        $rows = $this->csvRows($this->get('/api/orders/export' . $query . '&per_page=1'));
        $this->assertSame(self::COLUMNS, array_shift($rows));
        $this->assertSame(
            ['2024-04-03 23:59:59', '2024-04-02 00:00:00', '2024-04-01 00:00:00'],
            array_column($rows, 0)
        );

        $numericLots = $this->getJson('/api/medications/search?lots[]=0007&lots[]=7' . $dates)->assertOk();
        $this->assertSame(['0007', '7'], array_column($numericLots->json('data'), 'lot_number'));

        foreach (['/api/orders', '/api/medications/search'] as $endpoint) {
            $single = $this->getJson($endpoint . '?lot=0007' . $dates)->assertOk();
            $this->getJson($endpoint . '?lots[]=0007' . $dates)->assertOk()->assertExactJson($single->json());
        }
        $singleExport = $this->csvRows($this->get('/api/orders/export?lot=0007' . $dates));
        $this->assertSame($singleExport, $this->csvRows($this->get('/api/orders/export?lots[]=0007' . $dates)));
    }

    /**
     * Comprueba que el listado, el CSV y la búsqueda de medicamentos validan los filtros de lotes.
     *
     * @param array<string, mixed> $filters Filtros incluidos en la petición.
     * @param string $field Campo que debe figurar entre los errores de validación.
     *
     * @return void
     */
    #[DataProvider('invalidLotLists')]
    public function test_order_listing_csv_and_medication_search_validate_lot_lists(array $filters, string $field): void
    {
        $this->actingAs($this->reader, 'api');

        foreach (['/api/orders', '/api/orders/export', '/api/medications/search'] as $endpoint) {
            $this->json('GET', $endpoint, $filters)
                ->assertUnprocessable()
                ->assertJsonValidationErrors($field);
        }
    }

    /**
     * Proporciona combinaciones de lotes y fechas que deben producir errores de validación.
     *
     * @return array<string, array{array<string, mixed>, string}> Filtros inválidos y campo rechazado.
     */
    public static function invalidLotLists(): array
    {
        return [
            'singular and plural together' => [['lot' => '0007', 'lots' => ['7']], 'lot'],
            'empty list' => [['lots' => []], 'lots'],
            'scalar' => [['lots' => '0007'], 'lots'],
            'associative array' => [['lots' => ['sample' => '0007']], 'lots'],
            'empty element' => [['lots' => ['']], 'lots.0'],
            'numeric element' => [['lots' => [7]], 'lots.0'],
            'long element' => [['lots' => [str_repeat('x', 256)]], 'lots.0'],
            'duplicate' => [['lots' => ['0007', '0007']], 'lots.1'],
            'dates without a lot' => [['end_date' => '2024-04-01'], 'lot'],
            'inverted dates' => [
                ['lots' => ['7'], 'start_date' => '2024-04-02', 'end_date' => '2024-04-01'],
                'end_date',
            ],
        ];
    }

    /**
     * Comprueba que sin coincidencias se obtienen una lista vacía y un CSV con solo el encabezado.
     */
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

    /**
     * Verifica que el conteo de medicamentos de cada compra incluye las líneas repetidas al paginar.
     */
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

    /**
     * Comprueba que un cliente solo puede listar, descargar y abrir sus propios pedidos.
     */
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

        $query = '?' . http_build_query([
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
            ->assertJsonMissingPath('data.0.lot_numbers')
            ->assertJsonMissingPath('data.0.medications')
            ->assertJsonPath('data.0.medications_count', 1);

        $this->getJson('/api/orders?per_page=1&page=2')
            ->assertOk()
            ->assertJsonPath('data.0.id', $first->id);

        $list = $this->getJson('/api/orders' . $query)
            ->assertOk()
            ->assertJsonPath('pagination.total', 2);
        $this->assertSame([$second->id, $first->id], array_column($list->json('data'), 'id'));

        $rows = $this->csvRows($this->get('/api/orders/export' . $query));
        $this->assertSame(self::COLUMNS, array_shift($rows));
        $this->assertSame(['2024-04-03 00:00:00', '2024-04-01 00:00:00'], array_column($rows, 0));
        $this->assertSame([$this->customer->email, $this->customer->email], array_column($rows, 2));

        $this->getJson('/api/orders/' . $first->id)
            ->assertOk()
            ->assertJsonPath('data.customer.id', $this->customer->id)
            ->assertJsonPath('data.medications.0.id', $lot->id);

        $this->getJson('/api/orders/' . $foreign->id . '?customer_id=' . $other->id)
            ->assertNotFound();
    }

    /**
     * Comprueba que una cuenta cliente sin vínculo obtiene una bandeja y un CSV sin compras.
     */
    public function test_an_unlinked_customer_receives_no_orders_or_csv_records(): void
    {
        $account = User::create(['username' => 'unlinked', 'password' => 'test-password', 'role' => 'cliente']);
        $this->actingAs($account, 'api');
        $order = $this->order('2024-04-01');

        $this->getJson('/api/orders?customer_id=' . $this->customer->id)
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('pagination.total', 0);

        $download = $this->get('/api/orders/export');
        $this->assertSame([self::COLUMNS], $this->csvRows($download));

        $this->getJson('/api/orders/' . $order->id)->assertNotFound();
    }

    /**
     * Verifica que el CSV protege los nombres con aspecto de fórmula y los teléfonos con prefijo internacional.
     */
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

    /**
     * Comprueba que el listado y la exportación rechazan los mismos parámetros inválidos.
     *
     * @param string $query Cadena de consulta con parámetros inválidos.
     * @param string $field Campo que debe figurar entre los errores de validación.
     *
     * @return void
     */
    #[DataProvider('invalidFilters')]
    public function test_both_endpoints_reject_invalid_query_parameters(string $query, string $field): void
    {
        $this->actingAs($this->reader, 'api');
        foreach (['/api/orders', '/api/orders/export'] as $endpoint) {
            $this->getJson($endpoint . '?' . $query)
                ->assertUnprocessable()
                ->assertJsonValidationErrors($field);
        }
    }

    /**
     * Proporciona filtros de página, estado, lote y fecha junto al campo que debe rechazarse.
     *
     * @return array<string, array{string, string}> Consulta y campo rechazado.
     */
    public static function invalidFilters(): array
    {
        return [
            'page below one' => ['page=0', 'page'],
            'fractional page' => ['page=1.5', 'page'],
            'page size below one' => ['per_page=0', 'per_page'],
            'page size over limit' => ['per_page=101', 'per_page'],
            'unknown alert status' => ['alert_status=read', 'alert_status'],
            'dates without lot' => ['start_date=2024-02-28', 'lot'],
            'invalid date' => ['lot=A&start_date=2024-02-30', 'start_date'],
            'inverted dates' => ['lot=A&start_date=2024-03-01&end_date=2024-02-29', 'end_date'],
        ];
    }

    /**
     * Verifica que el parámetro de formato se valida al descargar los pedidos.
     */
    public function test_export_format_is_validated_only_for_downloads(): void
    {
        $this->actingAs($this->reader, 'api');

        foreach (['html', 'pdf'] as $format) {
            $this->getJson('/api/orders/export?format=' . $format)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('format');
        }

        $this->getJson('/api/orders?format=pdf')
            ->assertOk()
            ->assertJsonPath('data', []);

        $download = $this->get('/api/orders/export?format=csv');
        $this->assertSame([self::COLUMNS], $this->csvRows($download));
    }

    /**
     * Comprueba que consultar y descargar pedidos requiere autenticación y permiso de lectura.
     */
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

    /**
     * Crea una compra en la fecha indicada y añade una línea si se proporciona un medicamento.
     *
     * @param string $purchaseDate Fecha de compra del pedido.
     * @param Medication|null $medication Medicamento utilizado en la compra de prueba.
     *
     * @return Order Pedido del cliente de prueba.
     */
    private function order(string $purchaseDate, ?Medication $medication = null): Order
    {
        $order = $this->customer->orders()->create(['purchase_date' => $purchaseDate]);
        if ($medication) {
            $order->items()->create(['medication_id' => $medication->id]);
        }

        return $order;
    }

    /**
     * Crea compras dentro y fuera del intervalo de prueba y de los lotes buscados.
     *
     * @return list<int> Identificadores que deben coincidir, en el orden esperado.
     */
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

    /**
     * Valida el encabezado de la descarga y la marca de UTF-8, y lee las filas del CSV.
     *
     * @param TestResponse $response Respuesta de la API que se examina.
     *
     * @return list<list<string|null>> Filas del archivo, incluido el encabezado.
     */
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
