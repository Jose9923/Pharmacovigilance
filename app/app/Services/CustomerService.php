<?php

namespace App\Services;

use App\Models\Customer;
use App\Repositories\CustomerRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class CustomerService
{
    public function __construct(private CustomerRepository $customers) {}

    public function options(): Collection
    {
        return $this->customers->options();
    }

    public function all(): Collection
    {
        return $this->customers->all();
    }

    public function paginate(int $page, int $perPage): LengthAwarePaginator
    {
        return $this->customers->paginate($page, $perPage);
    }

    public function findOrFail(int $id): Customer
    {
        return $this->customers->findOrFail($id);
    }

    public function create(array $data): Customer
    {
        return $this->customers->create($data);
    }

    public function update(int $id, array $data): Customer
    {
        return $this->customers->update($id, $data);
    }

    public function delete(int $id): void
    {
        $this->customers->delete($id);
    }
}
