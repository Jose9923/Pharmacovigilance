<?php

namespace App\Repositories;

use App\Models\Alert;
use App\Models\Customer;
use App\Models\Medication;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\PurchaseDateRange;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AlertRepository
{
    public function all(): EloquentCollection
    {
        return Alert::query()->orderBy('id')->get();
    }

    public function findOrFail(int $id): Alert
    {
        return Alert::query()->findOrFail($id);
    }

    public function create(array $data): Alert
    {
        return Alert::query()->create($data);
    }

    public function update(int $id, array $data): Alert
    {
        $alert = $this->findOrFail($id);
        $alert->update($data);

        return $alert;
    }

    public function delete(int $id): void
    {
        $this->findOrFail($id)->delete();
    }

    public function lockOrders(array $orderIds): Collection
    {
        return Order::query()->whereKey($orderIds)->orderBy('id')->lockForUpdate()->get(['id', 'customer_id']);
    }

    public function lockAlert(int $id): Alert
    {
        return Alert::query()->lockForUpdate()->findOrFail($id);
    }

    public function lockPurchasedMedications(array $orderIds, ?int $medicationId = null): Collection
    {
        $purchasedIds = OrderItem::query()->select('medication_id')->whereIn('order_id', $orderIds);
        $medications = Medication::query()->whereIn('id', $purchasedIds);

        if ($medicationId !== null) {
            $medications->where('id', $medicationId);
        }

        return $medications->orderBy('id')->sharedLock()->get(['id']);
    }

    public function alreadyRecorded(int $orderId, int $medicationId, ?int $exceptId, string $channel): bool
    {
        $alerts = Alert::query()
            ->where('order_id', $orderId)
            ->where('medication_id', $medicationId)
            ->where('channel', $channel);

        if ($exceptId !== null) {
            $alerts->where('id', '!=', $exceptId);
        }

        return $alerts->exists();
    }

    public function ordersForLot(string $lot, array $orderIds, PurchaseDateRange $range): Collection
    {
        return $this->purchasesForLot($lot, $orderIds, $range)
            ->select('orders.id', 'orders.customer_id')
            ->distinct()
            ->get();
    }

    public function lockCustomer(int $customerId): Customer
    {
        return Customer::query()->lockForUpdate()->findOrFail($customerId);
    }

    public function pendingPurchases(int $customerId, string $lot, array $orderIds, string $channel, PurchaseDateRange $range): Collection
    {
        return $this->purchasesForLot($lot, $orderIds, $range)
            ->where('orders.customer_id', $customerId)
            ->whereNotExists(function (Builder $query) use ($channel) {
                $query->selectRaw('1')->from('alerts')
                    ->whereColumn('alerts.order_id', 'orders.id')
                    ->whereColumn('alerts.medication_id', 'medications.id')
                    ->where('alerts.channel', $channel);
            })
            ->select('orders.id as order_id', 'medications.id as medication_id', 'medications.name')
            ->distinct()
            ->get();
    }

    public function recordSent(int $actorId, int $customerId, Collection $purchases, string $channel): void
    {
        $sentAt = now();
        $rows = [];

        foreach ($purchases as $purchase) {
            $rows[] = [
                'user_id' => $actorId,
                'customer_id' => $customerId,
                'order_id' => $purchase->order_id,
                'medication_id' => $purchase->medication_id,
                'channel' => $channel,
                'sent_at' => $sentAt,
                'created_at' => $sentAt,
                'updated_at' => $sentAt,
            ];
        }

        Alert::query()->insert($rows);
    }

    private function purchasesForLot(string $lot, array $orderIds, PurchaseDateRange $range): Builder
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('medications', 'medications.id', '=', 'order_items.medication_id')
            ->whereIn('orders.id', $orderIds)
            ->where('orders.purchase_date', '>=', $range->start)
            ->where('orders.purchase_date', '<', $range->endExclusive)
            ->where('medications.lot_number', $lot);
    }
}
