<?php

namespace App\Repositories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Collection;

class CustomerRepository
{
    public function all(): Collection
    {
        return Customer::query()->orderBy('id')->get();
    }

    public function findOrFail(int $id): Customer
    {
        return Customer::query()->findOrFail($id);
    }

    public function create(array $data): Customer
    {
        return Customer::query()->create($data);
    }

    public function update(int $id, array $data): Customer
    {
        $customer = $this->findOrFail($id);
        $customer->update($data);

        return $customer;
    }

    public function delete(int $id): void
    {
        $this->findOrFail($id)->delete();
    }
}
