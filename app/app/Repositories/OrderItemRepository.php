<?php

namespace App\Repositories;

use App\Models\Alert;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Collection;

class OrderItemRepository
{
    public function all(): Collection
    {
        return OrderItem::query()->orderBy('id')->get();
    }

    public function findOrFail(int $id): OrderItem
    {
        return OrderItem::query()->findOrFail($id);
    }

    public function create(array $data): OrderItem
    {
        return OrderItem::query()->create($data);
    }

    public function update(OrderItem $item, array $data): OrderItem
    {
        $item->update($data);

        return $item;
    }

    public function delete(OrderItem $item): void
    {
        $item->delete();
    }

    public function lockOrders(array $ids): void
    {
        Order::query()->orderBy('id')->lockForUpdate()->findOrFail($ids, ['id']);
    }

    public function lockForUpdate(int $id): OrderItem
    {
        return OrderItem::query()->lockForUpdate()->findOrFail($id);
    }

    public function hasAlert(OrderItem $item): bool
    {
        return Alert::query()
            ->where('order_id', $item->order_id)
            ->where('medication_id', $item->medication_id)
            ->exists();
    }

    public function hasAnotherItem(OrderItem $item, ?int $medicationId = null): bool
    {
        $others = OrderItem::query()
            ->where('order_id', $item->order_id)
            ->where('id', '!=', $item->id);
        if ($medicationId !== null) {
            $others->where('medication_id', $medicationId);
        }

        return $others->exists();
    }
}
