<?php

namespace App\Repositories;

use App\Models\Customer;
use App\Models\Order;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class CustomerRepository
{
    public function options(): Collection
    {
        return Customer::query()->orderBy('name')->orderBy('id')->get(['id', 'name']);
    }

    public function all(): Collection
    {
        return Customer::query()->orderBy('id')->get();
    }

    public function paginate(int $page, int $perPage): LengthAwarePaginator
    {
        return QueryPagination::paginate(Customer::query()->orderBy('id'), $page, $perPage);
    }

    public function findOrFail(int $id): Customer
    {
        return Customer::query()->findOrFail($id);
    }

    public function create(array $data): Customer
    {
        return Customer::query()->create($data);
    }

    public function lockOrderIds(int $customerId): array
    {
        return Order::query()->where('customer_id', $customerId)
            ->orderBy('id')->lockForUpdate()->pluck('id')->all();
    }

    public function update(Customer $customer, array $data): Customer
    {
        $customer->update($data);

        return $customer;
    }

    public function delete(int $id): void
    {
        $this->findOrFail($id)->delete();
    }
}
