<?php

namespace App\Repositories;

use App\Models\Order;
use App\Services\PurchaseDateRange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\LazyCollection;

class OrderRepository
{
    public function create(array $data): Order
    {
        return Order::query()->create($data);
    }

    public function paginate(array $filters, ?PurchaseDateRange $range): LengthAwarePaginator
    {
        $page = (int) ($filters['page'] ?? 1);
        $perPage = (int) ($filters['per_page'] ?? 15);
        $query = $this->listing($filters, $range);
        $total = $query->count();

        // Solo calculamos el desplazamiento cuando existe al menos una fila en esa página.
        $items = [];
        if ($total > 0 && $page - 1 <= intdiv($total - 1, $perPage)) {
            $items = $query->forPage($page, $perPage)->get();
        }

        return new LengthAwarePaginator($items, $total, $perPage, $page);
    }

    public function forExport(array $filters, ?PurchaseDateRange $range): LazyCollection
    {
        return $this->listing($filters, $range)->lazy(500);
    }

    private function listing(array $filters, ?PurchaseDateRange $range): Builder
    {
        $query = Order::query()
            ->select(['id', 'customer_id', 'purchase_date'])
            ->with('customer:id,name,email,phone')
            ->orderByDesc('purchase_date')
            ->orderByDesc('id');

        if ($range !== null) {
            $query->where('purchase_date', '>=', $range->start)
                ->where('purchase_date', '<', $range->endExclusive)
                ->whereRelation('medications', 'lot_number', '=', $filters['lot']);
        }

        return $query;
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
