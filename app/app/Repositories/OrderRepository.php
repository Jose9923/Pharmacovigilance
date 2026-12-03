<?php

namespace App\Repositories;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\PurchaseDateRange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\LazyCollection;

class OrderRepository
{
    public function create(array $data): Order
    {
        $order = Order::query()->create([
            'customer_id' => $data['customer_id'],
            'purchase_date' => $data['purchase_date'],
        ]);

        $order->medications()->attach($data['medication_ids']);

        return $order;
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

    public function countMatchingItems(Order $order, array $itemIds): int
    {
        return $order->items()->whereIn('id', $itemIds)->count();
    }

    public function applyItemChanges(Order $order, array $items, array $removedIds): void
    {
        $newMedications = [];
        foreach ($items as $item) {
            if (isset($item['id'])) {
                $order->items()->where('id', $item['id'])->update(['medication_id' => $item['medication_id']]);
            } else {
                $newMedications[] = $item['medication_id'];
            }
        }

        if ($newMedications !== []) {
            $order->medications()->attach($newMedications);
        }
        if ($removedIds !== []) {
            $order->items()->whereIn('id', $removedIds)->delete();
        }
    }

    public function hasItems(Order $order): bool
    {
        return $order->items()->exists();
    }

    public function hasAlertWithoutMedication(Order $order): bool
    {
        $remainingMedications = OrderItem::where('order_id', $order->id)->select('medication_id');

        return $order->alerts()->whereNotIn('medication_id', $remainingMedications)->exists();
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

    public function delete(Order $order): void
    {
        $order->items()->delete();
        $order->delete();
    }
}
