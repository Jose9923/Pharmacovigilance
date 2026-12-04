<?php

namespace App\Services;

use App\Models\OrderItem;
use App\Repositories\OrderItemRepository;
use App\Repositories\OrderRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class OrderItemService
{
    public function __construct(private readonly OrderItemRepository $items, private readonly OrderRepository $orders) {}

    public function all(): Collection
    {
        return $this->items->all();
    }

    public function findOrFail(int $id): OrderItem
    {
        return $this->items->findOrFail($id);
    }

    public function create(array $data): OrderItem
    {
        DB::beginTransaction();

        try {
            $this->items->lockOrders([(int) $data['order_id']]);
            $item = $this->items->create($data);
            $this->orders->refreshAlertStatuses([$item->order_id]);
            DB::commit();

            return $item;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    public function update(int $id, array $data): OrderItem
    {
        $original = $this->items->findOrFail($id);
        $orderId = (int) ($data['order_id'] ?? $original->order_id);
        DB::beginTransaction();

        try {
            $item = $this->lockForChange($original, $orderId);
            $movesToAnotherOrder = $orderId !== (int) $item->order_id;
            $medicationId = (int) ($data['medication_id'] ?? $item->medication_id);
            if ($movesToAnotherOrder || $medicationId !== (int) $item->medication_id) {
                $this->ensurePurchaseCanBeRemoved($item, removesLine: $movesToAnotherOrder);
            }

            $item = $this->items->update($item, $data);
            $this->orders->refreshAlertStatuses([$original->order_id, $item->order_id]);
            DB::commit();

            return $item;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    public function delete(int $id): void
    {
        $original = $this->items->findOrFail($id);
        DB::beginTransaction();

        try {
            $item = $this->lockForChange($original, (int) $original->order_id);
            $this->ensurePurchaseCanBeRemoved($item, removesLine: true);
            $this->items->delete($item);
            $this->orders->refreshAlertStatuses([$item->order_id]);
            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    private function lockForChange(OrderItem $original, int $destinationId): OrderItem
    {
        // The original parent was read before the transaction. Recheck it under the order locks.
        $this->items->lockOrders(array_unique([(int) $original->order_id, $destinationId]));
        $item = $this->items->lockForUpdate($original->id);
        if ((int) $item->order_id !== (int) $original->order_id) {
            throw new ConflictHttpException('This item has moved to another order. Reload the order and try again.');
        }

        return $item;
    }

    private function ensurePurchaseCanBeRemoved(OrderItem $item, bool $removesLine): void
    {
        if ($this->items->hasAlert($item) && ! $this->items->hasAnotherItem($item, $item->medication_id)) {
            throw new ConflictHttpException('This medication must stay on the order because alerts have already been sent for it.');
        }

        if ($removesLine && ! $this->items->hasAnotherItem($item)) {
            throw new ConflictHttpException('An order must contain at least one medication.');
        }
    }
}
