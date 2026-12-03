<?php

namespace App\Services;

use App\Models\Order;
use App\Repositories\OrderRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class OrderService
{
    public function __construct(private readonly OrderRepository $orders) {}

    public function all(): Collection
    {
        return $this->orders->all();
    }

    public function create(array $data): Order
    {
        return $this->orders->create($data);
    }

    public function listOrders(array $filters): Collection
    {
        return isset($filters['lot']) ? $this->searchByLot($filters) : $this->all();
    }

    public function searchByLot(array $filters): Collection
    {
        $range = PurchaseDateRange::fromFilters($filters);

        return $this->orders->searchByLot($filters['lot'], $range->start, $range->endExclusive);
    }

    public function findOrFail(int $id): Order
    {
        return $this->orders->findOrFail($id);
    }

    public function update(int $id, array $data): Order
    {
        DB::beginTransaction();

        try {
            $order = $this->orders->lockForUpdate($id);
            if (isset($data['customer_id']) && (int) $data['customer_id'] !== (int) $order->customer_id
                && $this->orders->hasAlerts($order)) {
                throw new ConflictHttpException('El pedido tiene alertas enviadas al comprador registrado.');
            }

            $order = $this->orders->updateLockedOrder($order, $data);
            DB::commit();

            return $order;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    public function delete(int $id): void
    {
        $this->orders->delete($id);
    }
}
