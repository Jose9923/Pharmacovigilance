<?php

namespace App\Services;

use App\Exports\OrdersExport;
use App\Models\Order;
use App\Models\User;
use App\Repositories\OrderRepository;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use SplTempFileObject;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class OrderService
{
    public function __construct(private readonly OrderRepository $orders, private OrdersExport $export) {}

    public function create(array $data): Order
    {
        return $this->orders->create($data);
    }

    public function listOrders(array $filters, User $viewer): LengthAwarePaginator
    {
        return $this->orders->paginate($filters, $this->purchaseDateRange($filters), $viewer);
    }

    public function exportOrders(array $filters, User $viewer): SplTempFileObject
    {
        DB::beginTransaction();

        try {
            $orders = $this->orders->forExport($filters, $this->purchaseDateRange($filters), $viewer);
            $file = $this->export->csv($orders);

            DB::commit();

            return $file;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    private function purchaseDateRange(array $filters): ?PurchaseDateRange
    {
        return isset($filters['lot']) ? PurchaseDateRange::fromFilters($filters) : null;
    }

    public function findOrFail(int $id, User $viewer): Order
    {
        return $this->orders->findOrFail($id, $viewer);
    }

    public function update(int $id, array $data): Order
    {
        DB::beginTransaction();

        try {
            $order = $this->orders->lockForUpdate($id);
            if (isset($data['customer_id']) && (int) $data['customer_id'] !== (int) $order->customer_id
                && $this->orders->hasAlerts($order)) {
                throw new ConflictHttpException('The customer cannot be changed because alerts for this order have already been sent to the current customer.');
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
