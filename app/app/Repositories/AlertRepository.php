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

/**
 * Consulta las compras por lote y conserva la auditoría de alertas por pedido, medicamento y canal.
 */
class AlertRepository
{
    /**
     * Lista los registros de alerta en orden de identificador.
     *
     * @return EloquentCollection<int, Alert>
     */
    public function all(): EloquentCollection
    {
        return Alert::query()->orderBy('id')->get();
    }

    /**
     * Busca un registro de envío por su identificador.
     *
     * @param int $id Identificador de la alerta.
     *
     * @return Alert
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException Si el registro solicitado no existe.
     */
    public function findOrFail(int $id): Alert
    {
        return Alert::query()->findOrFail($id);
    }

    /**
     * Inserta un registro de envío en la auditoría de alertas.
     *
     * @param array<string, mixed> $data Campos de auditoría de la compra y del envío.
     *
     * @return Alert
     */
    public function create(array $data): Alert
    {
        return Alert::query()->create($data);
    }

    /**
     * Guarda las correcciones de un registro de envío.
     *
     * @param Alert $alert Registro del envío sobre el que se opera.
     * @param array<string, mixed> $data Campos de auditoría de la compra y del envío.
     *
     * @return Alert
     */
    public function update(Alert $alert, array $data): Alert
    {
        $alert->update($data);

        return $alert;
    }

    /**
     * Elimina el registro de envío indicado.
     *
     * @param Alert $alert Registro del envío sobre el que se opera.
     *
     * @return void
     */
    public function delete(Alert $alert): void
    {
        $alert->delete();
    }

    /**
     * Bloquea los pedidos en orden de identificador y devuelve el cliente asociado a cada uno.
     *
     * @param array<int, int> $orderIds Identificadores de los pedidos seleccionados.
     *
     * @return Collection<int, Order>
     */
    public function lockOrders(array $orderIds): Collection
    {
        return Order::query()->whereKey($orderIds)->orderBy('id')->lockForUpdate()->get(['id', 'customer_id']);
    }

    /**
     * Bloquea una alerta para que su edición se realice sobre la versión vigente.
     *
     * @param int $id Identificador de la alerta.
     *
     * @return Alert
     */
    public function lockAlert(int $id): Alert
    {
        return Alert::query()->lockForUpdate()->findOrFail($id);
    }

    /**
     * Aplica un bloqueo de lectura a los medicamentos presentes en los pedidos seleccionados.
     *
     * @param array<int, int> $orderIds Identificadores de los pedidos seleccionados.
     * @param int|null $medicationId Identificador del medicamento por el que se desea restringir la búsqueda.
     *
     * @return Collection<int, Medication>
     */
    public function lockPurchasedMedications(array $orderIds, ?int $medicationId = null): Collection
    {
        $purchasedIds = OrderItem::query()->select('medication_id')->whereIn('order_id', $orderIds);
        $medications = Medication::query()->whereIn('id', $purchasedIds);

        if ($medicationId !== null) {
            $medications->where('id', $medicationId);
        }

        return $medications->orderBy('id')->sharedLock()->get(['id']);
    }

    /**
     * Comprueba si el envío de esa compra ya figura en el canal indicado.
     *
     * @param int $orderId Identificador del pedido.
     * @param int $medicationId Identificador del medicamento.
     * @param int|null $exceptId Identificador de la alerta que se excluye al comprobar duplicados.
     * @param string $channel Canal de notificación (email o sms).
     *
     * @return bool
     */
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

    /**
     * Obtiene cada pedido seleccionado una sola vez junto con su cliente.
     *
     * @param string $lot Número del lote afectado.
     * @param array<int, int> $orderIds Identificadores de los pedidos seleccionados.
     * @param PurchaseDateRange $range Periodo de compra, con límite final exclusivo.
     *
     * @return Collection<int, \stdClass> Pedidos con sus campos id y customer_id.
     */
    public function ordersForLot(string $lot, array $orderIds, PurchaseDateRange $range): Collection
    {
        return $this->purchasesForLot($lot, $orderIds, $range)
            ->select('orders.id', 'orders.customer_id')
            ->distinct()
            ->get();
    }

    /**
     * Bloquea los datos del cliente durante la preparación del envío.
     *
     * @param int $customerId Identificador del cliente titular de la compra.
     *
     * @return Customer
     */
    public function lockCustomer(int $customerId): Customer
    {
        return Customer::query()->lockForUpdate()->findOrFail($customerId);
    }

    /**
     * Busca las compras del cliente que aún carecen de alerta para ese canal y lote.
     *
     * @param int $customerId Identificador del cliente titular de la compra.
     * @param string $lot Número del lote afectado.
     * @param array<int, int> $orderIds Identificadores de los pedidos seleccionados.
     * @param string $channel Canal de notificación (email o sms).
     * @param PurchaseDateRange $range Periodo de compra, con límite final exclusivo.
     *
     * @return Collection<int, \stdClass> Filas con order_id, medication_id y name.
     */
    public function pendingPurchases(
        int $customerId,
        string $lot,
        array $orderIds,
        string $channel,
        PurchaseDateRange $range,
    ): Collection {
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

    /**
     * Inserta un registro por compra con el mismo responsable, canal y momento de envío.
     *
     * @param int $actorId Identificador del usuario responsable del envío.
     * @param int $customerId Identificador del cliente titular de la compra.
     * @param Collection<int, \stdClass> $purchases Compras pendientes con identificador de pedido y medicamento.
     * @param string $channel Canal de notificación (email o sms).
     *
     * @return void
     */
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

    /**
     * Restringe las líneas de compra a los pedidos, el lote y el periodo solicitados.
     *
     * @param string $lot Número del lote afectado.
     * @param array<int, int> $orderIds Identificadores de los pedidos seleccionados.
     * @param PurchaseDateRange $range Periodo de compra, con límite final exclusivo.
     *
     * @return Builder
     */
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
