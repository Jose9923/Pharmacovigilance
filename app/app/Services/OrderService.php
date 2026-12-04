<?php

namespace App\Services;

use App\Exports\OrdersExport;
use App\Models\Order;
use App\Models\User;
use App\Repositories\OrderRepository;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SplTempFileObject;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class OrderService
{
    public function __construct(private readonly OrderRepository $orders, private OrdersExport $export) {}

    public function create(array $data): Order
    {
        DB::beginTransaction();

        try {
            $order = $this->orders->create($data);
            $order->refresh();
            DB::commit();

            return $order;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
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
        if (isset($filters['lot']) || isset($filters['lots'])) {
            return PurchaseDateRange::fromFilters($filters);
        }

        return null;
    }

    public function findOrFail(int $id, User $viewer): Order
    {
        return $this->orders->findOrFail($id, $viewer);
    }

    public function update(int $id, array $data, User $user): Order
    {
        DB::beginTransaction();

        try {
            $order = $this->orders->lockForUpdate($id);
            if (isset($data['customer_id']) && (int) $data['customer_id'] !== (int) $order->customer_id
                && $this->orders->hasAlerts($order)) {
                throw new ConflictHttpException('The customer cannot be changed because alerts for this order have already been sent to the current customer.');
            }

            $this->updateItems($order, $data['items'] ?? [], $data['removed_item_ids'] ?? [], $user);
            unset($data['items'], $data['removed_item_ids']);
            $order = $this->orders->updateLockedOrder($order, $data);
            $this->orders->refreshAlertStatuses([$order->id]);
            $order->refresh();
            DB::commit();

            return $order;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    private function updateItems(Order $order, array $items, array $removedIds, User $user): void
    {
        if ($removedIds !== [] && ! in_array('operations.delete', $user->permissions(), true)) {
            throw new AuthorizationException('You do not have permission to remove order lines.');
        }

        $existingIds = array_merge(array_column($items, 'id'), $removedIds);
        if ($existingIds !== [] && $this->orders->countMatchingItems($order, $existingIds) !== count($existingIds)) {
            throw ValidationException::withMessages(['items' => 'Select distinct lines belonging to this order.']);
        }

        $this->orders->applyItemChanges($order, $items, $removedIds);
        if (! $this->orders->hasItems($order)) {
            throw new ConflictHttpException('An order must contain at least one medication.');
        }
        if ($existingIds !== [] && $this->orders->hasAlertWithoutMedication($order)) {
            throw new ConflictHttpException('Medications with sent alerts must stay on this order.');
        }
    }

    public function delete(int $id): void
    {
        DB::beginTransaction();

        try {
            $order = $this->orders->lockForUpdate($id);
            if ($this->orders->hasAlerts($order)) {
                throw new ConflictHttpException('This order cannot be deleted because it has recorded alerts.');
            }

            $this->orders->delete($order);
            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }
}
