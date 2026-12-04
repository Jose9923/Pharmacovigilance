<?php

namespace App\Services;

use App\Models\Customer;
use App\Repositories\CustomerRepository;
use App\Repositories\OrderRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Throwable;

class CustomerService
{
    public function __construct(private CustomerRepository $customers, private OrderRepository $orders) {}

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
        DB::beginTransaction();

        try {
            $orderIds = [];
            if (array_key_exists('phone', $data)) {
                $orderIds = $this->customers->lockOrderIds($id);
            }
            $customer = $this->customers->findOrFail($id);
            $previousPhone = $customer->phone;
            $this->customers->update($customer, $data);
            if ($customer->phone !== $previousPhone) {
                $this->orders->refreshAlertStatuses($orderIds);
            }
            DB::commit();

            return $customer;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    public function delete(int $id): void
    {
        $this->customers->delete($id);
    }
}
