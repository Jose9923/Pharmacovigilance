<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Medication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CatalogPaginationTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
        ]);
    }

    public function test_catalogs_return_all_records_without_pagination(): void
    {
        $admin = $this->signInAsAdmin();
        $catalogs = $this->createCatalogs($admin, 17);

        foreach ($catalogs as $resource => $ids) {
            $response = $this->getJson("/api/$resource");

            $response->assertOk();
            $response->assertJsonMissingPath('pagination');
            $this->assertSame($ids, $response->json('data.*.id'));
        }
    }

    public function test_catalog_pages_keep_records_in_id_order(): void
    {
        $admin = $this->signInAsAdmin();
        $catalogs = $this->createCatalogs($admin, 17);

        foreach ($catalogs as $resource => $ids) {
            $first = $this->getJson("/api/$resource?page=1");
            $second = $this->getJson("/api/$resource?page=2");

            $first->assertOk();
            $first->assertJsonPath('pagination', [
                'current_page' => 1,
                'last_page' => 2,
                'per_page' => 15,
                'total' => count($ids),
            ]);
            $this->assertSame(array_slice($ids, 0, 15), $first->json('data.*.id'));

            $second->assertOk();
            $second->assertJsonPath('pagination.current_page', 2);
            $this->assertSame(array_slice($ids, 15), $second->json('data.*.id'));
        }
    }

    public function test_catalogs_accept_custom_page_sizes(): void
    {
        $admin = $this->signInAsAdmin();
        $catalogs = $this->createCatalogs($admin);

        foreach ($catalogs as $resource => $ids) {
            $single = $this->getJson("/api/$resource?per_page=1");
            $single->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $ids[0])
                ->assertJsonPath('pagination.current_page', 1)
                ->assertJsonPath('pagination.last_page', count($ids));

            $all = $this->getJson("/api/$resource?per_page=100");
            $all->assertOk()
                ->assertJsonCount(count($ids), 'data')
                ->assertJsonPath('pagination.per_page', 100)
                ->assertJsonPath('pagination.last_page', 1);
        }
    }

    public function test_pages_beyond_the_catalog_are_empty(): void
    {
        $admin = $this->signInAsAdmin();
        $catalogs = $this->createCatalogs($admin);

        foreach ($catalogs as $resource => $ids) {
            $response = $this->getJson("/api/$resource?page=".PHP_INT_MAX);

            $response->assertOk()
                ->assertJsonPath('data', [])
                ->assertJsonPath('pagination.current_page', PHP_INT_MAX)
                ->assertJsonPath('pagination.total', count($ids));
        }
    }

    #[DataProvider('invalidPagination')]
    public function test_catalogs_reject_invalid_pagination(string $query): void
    {
        $this->signInAsAdmin();

        foreach (['customers', 'medications', 'users'] as $resource) {
            $response = $this->getJson("/api/$resource?$query");

            $response->assertUnprocessable()
                ->assertJsonValidationErrors(['page', 'per_page']);
        }
    }

    public static function invalidPagination(): array
    {
        return [
            'outside limits' => ['page=0&per_page=101'],
            'fractional page and zero size' => ['page=1.5&per_page=0'],
            'blank values' => ['page=&per_page='],
        ];
    }

    public function test_guests_cannot_read_catalog_pages(): void
    {
        foreach (['customers', 'medications', 'users'] as $resource) {
            $this->getJson("/api/$resource?page=1")->assertUnauthorized();
        }
    }

    public function test_operators_can_read_customer_and_medication_pages(): void
    {
        $operator = User::create([
            'username' => 'operator',
            'password' => 'test-password',
            'role' => 'operador',
        ]);
        $this->actingAs($operator, 'api');

        $this->getJson('/api/users?page=1')->assertForbidden();
        $this->getJson('/api/customers?page=1')
            ->assertOk()
            ->assertJsonPath('pagination.total', 0);
        $this->getJson('/api/medications?page=1')
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    private function signInAsAdmin(): User
    {
        $admin = User::create([
            'username' => 'admin',
            'password' => 'test-password',
            'role' => 'administrador',
        ]);
        $this->actingAs($admin, 'api');

        return $admin;
    }

    private function createCatalogs(User $admin, int $count = 2): array
    {
        $ids = ['users' => [$admin->id], 'customers' => [], 'medications' => []];

        for ($number = 1; $number <= $count; $number++) {
            $ids['users'][] = User::create([
                'username' => "user$number",
                'password' => 'test-password',
            ])->id;
            $ids['customers'][] = Customer::create([
                'name' => "Customer $number",
                'email' => "$number@example.test",
            ])->id;
            $ids['medications'][] = Medication::create([
                'name' => "Medication $number",
                'lot_number' => "LOT-$number",
            ])->id;
        }

        return $ids;
    }
}
