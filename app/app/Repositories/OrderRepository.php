<?php

namespace App\Repositories;

use App\Models\Order;
use App\Models\User;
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

    public function paginate(array $filters, ?PurchaseDateRange $range, User $viewer): LengthAwarePaginator
    {
        $orders = $this->listing($filters, $range, $viewer);
        if ($viewer->role === 'cliente') {
            $orders->selectRaw('(
                SELECT COUNT(*)
                FROM order_items
                WHERE order_items.order_id = orders.id
            ) AS medications_count');
        }

        return QueryPagination::paginate(
            $orders,
            (int) ($filters['page'] ?? 1),
            (int) ($filters['per_page'] ?? 15),
        );
    }

    public function forExport(array $filters, ?PurchaseDateRange $range, User $viewer): LazyCollection
    {
        return $this->listing($filters, $range, $viewer)->lazy(500);
    }

    private function visibleTo(User $viewer): Builder
    {
        $query = Order::query();
        if ($viewer->role === 'cliente') {
            $customer = User::query()->select('customer_id')->where('id', $viewer->id);
            $query->whereIn('orders.customer_id', $customer);
        }

        return $query;
    }

    private function listing(array $filters, ?PurchaseDateRange $range, User $viewer): Builder
    {
        $query = $this->visibleTo($viewer)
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

    public function findOrFail(int $id, User $viewer): Order
    {
        return $this->visibleTo($viewer)->with(['customer:id,name,email,phone', 'medications'])->findOrFail($id);
    }

    public function update(int $id, array $data): Order
    {
        $order = Order::with(['customer:id,name,email,phone', 'medications'])->findOrFail($id);
        $order->update($data);

        return $order;
    }

    public function delete(int $id): void
    {
        Order::query()->findOrFail($id)->delete();
    }
}
