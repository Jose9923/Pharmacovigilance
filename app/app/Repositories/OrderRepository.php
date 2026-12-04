<?php

namespace App\Repositories;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\PurchaseDateRange;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

/**
 * Consulta los pedidos visibles, sus medicamentos y los estados de envío por canal.
 */
class OrderRepository
{
    private const ALERT_STATUS = "CASE
        WHEN email_status = 'sent' AND sms_status = 'pending' THEN 'sms_pending'
        WHEN email_status = 'sent' THEN 'sent'
        WHEN sms_status = 'sent' THEN 'email_pending'
        ELSE 'pending'
    END";

    /**
     * Inserta el pedido y asocia los medicamentos seleccionados.
     *
     * @param array{customer_id: int, purchase_date: string, medication_ids: list<int>} $data Compra validada.
     *
     * @return Order
     */
    public function create(array $data): Order
    {
        $order = Order::query()->create([
            'customer_id' => $data['customer_id'],
            'purchase_date' => $data['purchase_date'],
        ]);

        $order->medications()->attach($data['medication_ids']);

        return $order;
    }

    /**
     * Obtiene la página de pedidos con los datos que corresponden al rol del usuario.
     *
     * @param array<string, mixed> $filters Lotes, fechas y estado de alerta según la consulta.
     * @param PurchaseDateRange|null $range Periodo de compra, si la búsqueda incluye lotes.
     * @param User $viewer Usuario que consulta la bandeja o la exportación.
     *
     * @return LengthAwarePaginator<int, Order>
     */
    public function paginate(array $filters, ?PurchaseDateRange $range, User $viewer): LengthAwarePaginator
    {
        $orders = $this->listing($filters, $range, $viewer, includeStatus: true);
        $isCustomer = $viewer->role === 'cliente';
        if ($isCustomer) {
            $orders->withCount('items as medications_count');
        } else {
            $orders->with('medications:id,name,lot_number');
        }

        $page = QueryPagination::paginate(
            $orders,
            (int) ($filters['page'] ?? 1),
            (int) ($filters['per_page'] ?? 15),
        );
        if ($isCustomer) {
            return $page;
        }

        $canSendAlerts = in_array('alerts.send', $viewer->permissions(), true);
        foreach ($page as $order) {
            $lots = $order->medications->pluck('lot_number')->all();
            $order->lot_numbers = array_values(array_unique($lots, SORT_STRING));
            if (! $canSendAlerts) {
                $order->unsetRelation('medications');
            }
        }

        return $page;
    }

    /**
     * Lee por bloques de 500 los pedidos visibles que corresponden a la exportación.
     *
     * @param array<string, mixed> $filters Lotes, fechas y estado de alerta según la consulta.
     * @param PurchaseDateRange|null $range Periodo de compra, si la búsqueda incluye lotes.
     * @param User $viewer Usuario que consulta la bandeja o la exportación.
     *
     * @return LazyCollection<int, Order>
     */
    public function forExport(array $filters, ?PurchaseDateRange $range, User $viewer): LazyCollection
    {
        return $this->listing($filters, $range, $viewer, includeStatus: false)->lazy(500);
    }

    /**
     * Restringe la consulta al cliente vinculado cuando el usuario tiene rol de cliente.
     *
     * @param User $viewer Usuario que consulta la bandeja o la exportación.
     *
     * @return Builder<Order>
     */
    private function visibleTo(User $viewer): Builder
    {
        $query = Order::query();
        if ($viewer->role === 'cliente') {
            $customer = User::query()->select('customer_id')->where('id', $viewer->id);
            $query->whereIn('orders.customer_id', $customer);
        }

        return $query;
    }

    /**
     * Aplica los filtros y ordena las compras por fecha e identificador descendentes.
     *
     * @param array<string, mixed> $filters Lotes, fechas y estado de alerta según la consulta.
     * @param PurchaseDateRange|null $range Periodo de compra, si la búsqueda incluye lotes.
     * @param User $viewer Usuario que consulta la bandeja o la exportación.
     * @param bool $includeStatus Indica si el listado debe incluir el estado de alerta para el personal.
     *
     * @return Builder<Order>
     *
     * @throws AuthorizationException Si una cuenta de cliente utiliza el filtro de estado de alerta.
     */
    private function listing(array $filters, ?PurchaseDateRange $range, User $viewer, bool $includeStatus): Builder
    {
        $status = $filters['alert_status'] ?? null;
        if ($viewer->role === 'cliente' && $status !== null) {
            throw new AuthorizationException('Only staff can filter orders by alert status.');
        }

        $query = $this->visibleTo($viewer)
            ->select(['orders.id', 'orders.customer_id', 'orders.purchase_date']);

        $lots = [];
        if ($range !== null) {
            $lots = $filters['lots'] ?? [$filters['lot']];
            $query->where('purchase_date', '>=', $range->start)
                ->where('purchase_date', '<', $range->endExclusive)
                ->whereHas('medications', function (Builder $medications) use ($lots) {
                    $medications->whereIn('lot_number', $lots);
                });
        }

        if ($viewer->role !== 'cliente' && ($includeStatus || $status !== null)) {
            $query = $this->withAlertStatus($query, $lots, $status);
        }

        return $query->with('customer:id,name,email,phone')
            ->orderByDesc('orders.purchase_date')
            ->orderByDesc('orders.id');
    }

    /**
     * Agrega los estados por canal y aplica el filtro general o específico del canal.
     *
     * @param Builder<Order> $orders Consulta de pedidos a la que se añaden los estados.
     * @param list<string> $lots Números de lote incluidos en la búsqueda.
     * @param string|null $filter Estado solicitado en la bandeja, si se eligió uno.
     *
     * @return Builder<Order>
     */
    private function withAlertStatus(Builder $orders, array $lots, ?string $filter): Builder
    {
        $orders->join('customers', 'customers.id', '=', 'orders.customer_id')
            ->addSelect('orders.alert_status_id')
            ->selectSub($this->channelStatus('email', $lots), 'email_status')
            ->selectSub($this->channelStatus('sms', $lots), 'sms_status');

        $query = Order::query()->fromSub($orders, 'orders')->select('orders.*');
        if ($lots === []) {
            $query->join('alert_statuses', 'alert_statuses.id', '=', 'orders.alert_status_id');
            $overallStatus = 'alert_statuses.name';
        } else {
            $overallStatus = self::ALERT_STATUS;
        }
        $query->selectRaw("$overallStatus AS alert_status");

        if ($filter === 'email_pending') {
            $query->where('email_status', 'pending');
        } elseif ($filter === 'sms_pending') {
            $query->where('sms_status', 'pending');
        } elseif ($filter === 'pending') {
            $query->whereRaw("$overallStatus != ?", ['sent']);
        } elseif ($filter !== null) {
            $query->whereRaw("$overallStatus = ?", [$filter]);
        }

        return $query;
    }

    /**
     * Recalcula el estado persistido de los pedidos usando todas sus líneas y los canales disponibles.
     *
     * @param array<int, int> $orderIds Identificadores de los pedidos seleccionados.
     *
     * @return void
     */
    public function refreshAlertStatuses(array $orderIds): void
    {
        if ($orderIds === []) {
            return;
        }

        $channels = DB::table('customers')
            ->whereColumn('customers.id', 'orders.customer_id')
            ->selectSub($this->channelStatus('email', []), 'email_status')
            ->selectSub($this->channelStatus('sms', []), 'sms_status');

        $status = DB::query()->fromSub($channels, 'channels')
            ->join('alert_statuses', 'alert_statuses.name', '=', DB::raw(self::ALERT_STATUS))
            ->select('alert_statuses.id');

        DB::table('orders')->whereIntegerInRaw('id', $orderIds)->update(['alert_status_id' => $status]);
    }

    /**
     * Construye la consulta que determina si quedan medicamentos pendientes por canal.
     *
     * @param string $channel Canal de notificación (email o sms).
     * @param list<string> $lots Números de lote incluidos en la búsqueda.
     *
     * @return QueryBuilder
     */
    private function channelStatus(string $channel, array $lots): QueryBuilder
    {
        $items = DB::table('order_items')
            ->whereColumn('order_items.order_id', 'orders.id')
            ->leftJoin('alerts', function (JoinClause $join) use ($channel) {
                $join->on('alerts.order_id', '=', 'order_items.order_id')
                    ->on('alerts.medication_id', '=', 'order_items.medication_id')
                    ->where('alerts.channel', $channel);
            });

        if ($lots !== []) {
            $items->join('medications', 'medications.id', '=', 'order_items.medication_id')
                ->whereIn('medications.lot_number', $lots);
        }

        return $items->selectRaw("CASE
            WHEN ? = 'sms' AND NULLIF(TRIM(customers.phone), '') IS NULL THEN 'unavailable'
            WHEN COUNT(*) > 0 AND COUNT(alerts.id) = COUNT(*) THEN 'sent'
            ELSE 'pending'
        END", [$channel]);
    }

    /**
     * Bloquea el pedido para coordinar los cambios de cabecera, líneas o alertas.
     *
     * @param int $id Identificador del pedido.
     *
     * @return Order
     */
    public function lockForUpdate(int $id): Order
    {
        return Order::query()->lockForUpdate()->findOrFail($id);
    }

    /**
     * Comprueba si el pedido tiene alertas registradas.
     *
     * @param Order $order Pedido sobre el que se realiza la operación.
     *
     * @return bool
     */
    public function hasAlerts(Order $order): bool
    {
        return $order->alerts()->exists();
    }

    /**
     * Guarda los cambios de cabecera sobre el pedido bloqueado.
     *
     * @param Order $order Pedido sobre el que se realiza la operación.
     * @param array<string, mixed> $data Campos de cabecera que se desean guardar.
     *
     * @return Order
     */
    public function updateLockedOrder(Order $order, array $data): Order
    {
        $order->update($data);

        return $order;
    }

    /**
     * Cuenta las líneas seleccionadas que pertenecen al pedido.
     *
     * @param Order $order Pedido sobre el que se realiza la operación.
     * @param list<int> $itemIds Identificadores de las líneas que se desea comprobar.
     *
     * @return int
     */
    public function countMatchingItems(Order $order, array $itemIds): int
    {
        return $order->items()->whereIn('id', $itemIds)->count();
    }

    /**
     * Agrega, modifica y elimina únicamente las líneas indicadas del pedido.
     *
     * @param Order $order Pedido sobre el que se realiza la operación.
     * @param list<array{id?: int, medication_id: int}> $items Líneas que se deben crear o actualizar.
     * @param list<int> $removedIds Identificadores de las líneas que deben eliminarse.
     *
     * @return void
     */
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

    /**
     * Comprueba si el pedido conserva al menos una línea.
     *
     * @param Order $order Pedido sobre el que se realiza la operación.
     *
     * @return bool
     */
    public function hasItems(Order $order): bool
    {
        return $order->items()->exists();
    }

    /**
     * Detecta alertas cuyo medicamento ya no está en ninguna línea del pedido.
     *
     * @param Order $order Pedido sobre el que se realiza la operación.
     *
     * @return bool
     */
    public function hasAlertWithoutMedication(Order $order): bool
    {
        $remainingMedications = OrderItem::where('order_id', $order->id)->select('medication_id');

        return $order->alerts()->whereNotIn('medication_id', $remainingMedications)->exists();
    }

    /**
     * Busca un pedido visible para el usuario y carga su cliente y medicamentos.
     *
     * @param int $id Identificador del pedido.
     * @param User $viewer Usuario que consulta la bandeja o la exportación.
     *
     * @return Order
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException Si el pedido no existe o el usuario no tiene acceso.
     */
    public function findOrFail(int $id, User $viewer): Order
    {
        return $this->visibleTo($viewer)->with(['customer:id,name,email,phone', 'medications'])->findOrFail($id);
    }

    /**
     * Actualiza la cabecera del pedido con sus relaciones de cliente y medicamentos cargadas.
     *
     * @param int $id Identificador del pedido.
     * @param array<string, mixed> $data Campos de cabecera que se desean guardar.
     *
     * @return Order
     */
    public function update(int $id, array $data): Order
    {
        $order = Order::with(['customer:id,name,email,phone', 'medications'])->findOrFail($id);
        $order->update($data);

        return $order;
    }

    /**
     * Elimina las líneas de compra y después el pedido.
     *
     * @param Order $order Pedido sobre el que se realiza la operación.
     *
     * @return void
     */
    public function delete(Order $order): void
    {
        $order->items()->delete();
        $order->delete();
    }
}
