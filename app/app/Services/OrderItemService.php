<?php

namespace App\Services;

use App\Models\OrderItem;
use App\Repositories\OrderItemRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class OrderItemService
{
    public function __construct(private readonly OrderItemRepository $items) {}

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
        return $this->items->create($data);
    }

    public function update(int $id, array $data): OrderItem
    {
        DB::beginTransaction();

        try {
            $item = $this->items->lockForChange($id);
            $orderId = (int) ($data['order_id'] ?? $item->order_id);
            $medicationId = (int) ($data['medication_id'] ?? $item->medication_id);
            if ($orderId !== (int) $item->order_id || $medicationId !== (int) $item->medication_id) {
                $this->ensurePurchaseCanBeRemoved($item);
            }

            $item = $this->items->update($id, $data);
            DB::commit();

            return $item;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    public function delete(int $id): void
    {
        DB::beginTransaction();

        try {
            $item = $this->items->lockForChange($id);
            $this->ensurePurchaseCanBeRemoved($item);
            $this->items->delete($id);
            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    private function ensurePurchaseCanBeRemoved(OrderItem $item): void
    {
        if ($this->items->hasAlert($item) && ! $this->items->hasAnotherMatchingItem($item)) {
            throw new ConflictHttpException('This medication must stay on the order because alerts have already been sent for it.');
        }
    }
}
