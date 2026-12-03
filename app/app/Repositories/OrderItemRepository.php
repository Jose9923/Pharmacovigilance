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

    public function update(int $id, array $data): OrderItem
    {
        $item = $this->findOrFail($id);
        $item->update($data);

        return $item;
    }

    public function delete(int $id): void
    {
        $this->findOrFail($id)->delete();
    }

    public function lockForChange(int $id): OrderItem
    {
        // lockForUpdate es para cuando se va a modificar un registro, para que no lo modifique otro proceso al mismo tiempo
        $item = OrderItem::lockForUpdate()->findOrFail($id);

        Order::lockForUpdate()->findOrFail($item->order_id);

        return $item;
    }

    public function hasAlert(OrderItem $item): bool
    {
        return Alert::query()
            ->where('order_id', $item->order_id)
            ->where('medication_id', $item->medication_id)
            ->exists();
    }

    public function hasAnotherMatchingItem(OrderItem $item): bool
    {
        return OrderItem::query()
            ->where('order_id', $item->order_id)
            ->where('medication_id', $item->medication_id)
            ->where('id', '!=', $item->id)
            ->exists();
    }
}
