<?php

namespace App\Repositories;

use App\Models\Alert;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Collection;

/**
 * Consulta las líneas de pedido y las compras de medicamentos que tienen alertas.
 */
class OrderItemRepository
{
    /**
     * Obtiene las líneas de pedido en orden de identificador.
     *
     * @return Collection<int, OrderItem>
     */
    public function all(): Collection
    {
        return OrderItem::query()->orderBy('id')->get();
    }

    /**
     * Busca una línea de pedido por su identificador.
     *
     * @param int $id Identificador de la línea de pedido.
     *
     * @return OrderItem
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException Si el registro solicitado no existe.
     */
    public function findOrFail(int $id): OrderItem
    {
        return OrderItem::query()->findOrFail($id);
    }

    /**
     * Guarda la relación entre un pedido y un medicamento.
     *
     * @param array{order_id: int, medication_id: int} $data Identificadores del pedido y del medicamento.
     *
     * @return OrderItem
     */
    public function create(array $data): OrderItem
    {
        return OrderItem::query()->create($data);
    }

    /**
     * Guarda los cambios de pedido o medicamento en la línea indicada.
     *
     * @param OrderItem $item Línea de compra que se está consultando o modificando.
     * @param array{order_id?: int, medication_id?: int} $data Identificadores del pedido y del medicamento.
     *
     * @return OrderItem
     */
    public function update(OrderItem $item, array $data): OrderItem
    {
        $item->update($data);

        return $item;
    }

    /**
     * Elimina la línea de pedido indicada.
     *
     * @param OrderItem $item Línea de compra que se está consultando o modificando.
     *
     * @return void
     */
    public function delete(OrderItem $item): void
    {
        $item->delete();
    }

    /**
     * Bloquea todos los pedidos solicitados en orden de identificador.
     *
     * @param array<int, int> $ids Identificadores de los pedidos involucrados.
     *
     * @return void
     */
    public function lockOrders(array $ids): void
    {
        Order::query()->orderBy('id')->lockForUpdate()->findOrFail($ids, ['id']);
    }

    /**
     * Bloquea la línea de pedido antes de modificarla.
     *
     * @param int $id Identificador de la línea de pedido.
     *
     * @return OrderItem
     */
    public function lockForUpdate(int $id): OrderItem
    {
        return OrderItem::query()->lockForUpdate()->findOrFail($id);
    }

    /**
     * Comprueba si se notificó este medicamento para el pedido de la línea.
     *
     * @param OrderItem $item Línea de compra que se está consultando o modificando.
     *
     * @return bool
     */
    public function hasAlert(OrderItem $item): bool
    {
        return Alert::query()
            ->where('order_id', $item->order_id)
            ->where('medication_id', $item->medication_id)
            ->exists();
    }

    /**
     * Busca otra línea del pedido, opcionalmente con el mismo medicamento.
     *
     * @param OrderItem $item Línea de compra que se está consultando o modificando.
     * @param int|null $medicationId Identificador del medicamento por el que se desea restringir la búsqueda.
     *
     * @return bool
     */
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
