<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Medication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_catalogs_can_be_read_in_full_or_paged_in_id_order(): void
    {
        $admin = User::create(['username' => 'admin', 'password' => 'test-password', 'role' => 'administrador']);
        $this->actingAs($admin, 'api');
        $ids = ['users' => [$admin->id], 'customers' => [], 'medications' => []];
        for ($i = 1; $i <= 17; $i++) {
            $ids['users'][] = User::create(['username' => 'user'.$i, 'password' => 'test-password'])->id;
            $ids['customers'][] = Customer::create(['name' => 'Customer '.$i, 'email' => $i.'@example.test'])->id;
            $ids['medications'][] = Medication::create(['name' => 'Medication '.$i, 'lot_number' => 'LOT-'.$i])->id;
        }

        foreach ($ids as $resource => $expected) {
            $url = '/api/'.$resource;
            $all = $this->getJson($url)->assertOk()->assertJsonMissingPath('pagination');
            $this->assertSame($expected, array_column($all->json('data'), 'id'));

            $first = $this->getJson($url.'?page=1')->assertOk()
                ->assertJsonPath('pagination', [
                    'current_page' => 1, 'last_page' => 2, 'per_page' => 15, 'total' => count($expected),
                ]);
            $this->assertSame(array_slice($expected, 0, 15), array_column($first->json('data'), 'id'));
            $second = $this->getJson($url.'?page=2')->assertOk()->assertJsonPath('pagination.current_page', 2);
            $this->assertSame(array_slice($expected, 15), array_column($second->json('data'), 'id'));

            $this->getJson($url.'?per_page=1')->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $expected[0])->assertJsonPath('pagination.current_page', 1)
                ->assertJsonPath('pagination.last_page', count($expected));
            $this->getJson($url.'?per_page=100')->assertOk()->assertJsonCount(count($expected), 'data')
                ->assertJsonPath('pagination.per_page', 100)->assertJsonPath('pagination.last_page', 1);
            $this->getJson($url.'?page='.PHP_INT_MAX)->assertOk()->assertJsonPath('data', [])
                ->assertJsonPath('pagination.current_page', PHP_INT_MAX)->assertJsonPath('pagination.total', count($expected));
        }
    }

    public function test_catalogs_validate_supplied_page_numbers_and_sizes(): void
    {
        $admin = User::create(['username' => 'admin', 'password' => 'test-password', 'role' => 'administrador']);
        $this->actingAs($admin, 'api');
        foreach (['customers', 'medications', 'users'] as $resource) {
            foreach (['page=0&per_page=101', 'page=1.5&per_page=0', 'page=&per_page='] as $query) {
                $this->getJson('/api/'.$resource.'?'.$query)->assertUnprocessable()
                    ->assertJsonValidationErrors(['page', 'per_page']);
            }
        }
    }

    public function test_paged_catalogs_require_the_same_permissions_as_full_lists(): void
    {
        foreach (['customers', 'medications', 'users'] as $resource) {
            $this->getJson('/api/'.$resource.'?page=1')->assertUnauthorized();
        }
        $operator = User::create(['username' => 'operator', 'password' => 'test-password', 'role' => 'operador']);
        $this->actingAs($operator, 'api');
        $this->getJson('/api/users?page=1')->assertForbidden();
        $this->getJson('/api/customers?page=1')->assertOk()->assertJsonPath('pagination.total', 0);
        $this->getJson('/api/medications?page=1')->assertOk()->assertJsonPath('data', []);
    }
}
