<?php

namespace App\Repositories;

use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class OrderRepository
{
    public function create(array $data): Order
    {
        return Order::query()->create($data);
    }

    public function searchByLot(string $lot, string $start, string $endExclusive): Collection
    {
        return $this->listing()
            ->where('purchase_date', '>=', $start)
            ->where('purchase_date', '<', $endExclusive)
            ->whereRelation('medications', 'lot_number', '=', $lot)
            ->get();
    }

    public function all(): Collection
    {
        return $this->listing()->get();
    }

    private function listing(): Builder
    {
        return Order::query()
            ->select(['id', 'customer_id', 'purchase_date'])
            ->with('customer:id,name,email,phone')
            ->orderByDesc('purchase_date')
            ->orderByDesc('id');
    }

    public function lockForUpdate(int $id): Order
    {
        return Order::query()->lockForUpdate()->findOrFail($id);
    }

    public function hasAlerts(Order $order): bool
    {
        return $order->alerts()->exists();
    }

    public function updateLockedOrder(Order $order, array $data): Order
    {
        $order->update($data);

        return $order;
    }

    public function findOrFail(int $id): Order
    {
        return Order::query()
            ->with(['customer:id,name,email,phone', 'medications'])
            ->findOrFail($id);
    }

    public function update(int $id, array $data): Order
    {
        $order = $this->findOrFail($id);
        $order->update($data);

        return $order;
    }

    public function delete(int $id): void
    {
        $this->findOrFail($id)->delete();
    }
}
