<?php

namespace App\Services;

use App\Models\OrderItem;
use App\Repositories\OrderItemRepository;
use App\Repositories\OrderRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

/**
 * Gestiona las líneas de pedido conservando las compras que sustentan una alerta.
 */
class OrderItemService
{
    /**
     * Conecta las líneas con el cálculo del estado de alerta de cada pedido.
     *
     * @param OrderItemRepository $items Repositorio de las líneas de pedido.
     * @param OrderRepository $orders Repositorio de pedidos y sus estados de alerta.
     */
    public function __construct(private readonly OrderItemRepository $items, private readonly OrderRepository $orders)
    {
    }

    /**
     * Lista las líneas de pedido en orden de registro.
     *
     * @return Collection<int, OrderItem>
     */
    public function all(): Collection
    {
        return $this->items->all();
    }

    /**
     * Busca la línea que identifica una compra de medicamento.
     *
     * @param int $id Identificador de la línea de pedido.
     *
     * @return OrderItem
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException Si el registro solicitado no existe.
     */
    public function findOrFail(int $id): OrderItem
    {
        return $this->items->findOrFail($id);
    }

    /**
     * Añade una línea al pedido y recalcula sus alertas pendientes.
     *
     * @param array{order_id: int, medication_id: int} $data Identificadores del pedido y del medicamento.
     *
     * @return OrderItem
     */
    public function create(array $data): OrderItem
    {
        DB::beginTransaction();

        try {
            $this->items->lockOrders([(int) $data['order_id']]);
            $item = $this->items->create($data);
            $this->orders->refreshAlertStatuses([$item->order_id]);
            DB::commit();

            return $item;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    /**
     * Cambia una línea y recalcula el estado de los pedidos de origen y destino.
     *
     * @param int $id Identificador de la línea de pedido.
     * @param array{order_id?: int, medication_id?: int} $data Identificadores del pedido y del medicamento.
     *
     * @return OrderItem
     *
     * @throws ConflictHttpException Si el cambio invalida el pedido o una alerta existente.
     */
    public function update(int $id, array $data): OrderItem
    {
        $original = $this->items->findOrFail($id);
        $orderId = (int) ($data['order_id'] ?? $original->order_id);
        DB::beginTransaction();

        try {
            $item = $this->lockForChange($original, $orderId);
            $movesToAnotherOrder = $orderId !== (int) $item->order_id;
            $medicationId = (int) ($data['medication_id'] ?? $item->medication_id);
            if ($movesToAnotherOrder || $medicationId !== (int) $item->medication_id) {
                $this->ensurePurchaseCanBeRemoved($item, removesLine: $movesToAnotherOrder);
            }

            $item = $this->items->update($item, $data);
            $this->orders->refreshAlertStatuses([$original->order_id, $item->order_id]);
            DB::commit();

            return $item;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    /**
     * Quita una línea después de comprobar que el pedido y sus alertas conserven sus medicamentos.
     *
     * @param int $id Identificador de la línea de pedido.
     *
     * @return void
     *
     * @throws ConflictHttpException Si se elimina la última línea o se deja una alerta sin su medicamento.
     */
    public function delete(int $id): void
    {
        $original = $this->items->findOrFail($id);
        DB::beginTransaction();

        try {
            $item = $this->lockForChange($original, (int) $original->order_id);
            $this->ensurePurchaseCanBeRemoved($item, removesLine: true);
            $this->items->delete($item);
            $this->orders->refreshAlertStatuses([$item->order_id]);
            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    /**
     * Bloquea los pedidos involucrados y verifica que la línea siga en el pedido de origen.
     *
     * @param OrderItem $original Registro leído antes de iniciar la transacción.
     * @param int $destinationId Pedido al que se quiere asignar la línea.
     *
     * @return OrderItem
     *
     * @throws ConflictHttpException Si otra operación cambió el pedido de la línea.
     */
    private function lockForChange(OrderItem $original, int $destinationId): OrderItem
    {
        // La línea se leyó antes de la transacción. Se comprueba su pedido después del bloqueo.
        $this->items->lockOrders(array_unique([(int) $original->order_id, $destinationId]));
        $item = $this->items->lockForUpdate($original->id);
        if ((int) $item->order_id !== (int) $original->order_id) {
            throw new ConflictHttpException('This item has moved to another order. Reload the order and try again.');
        }

        return $item;
    }

    /**
     * Comprueba que el cambio conserve los medicamentos notificados y al menos una línea.
     *
     * @param OrderItem $item Línea de compra que se está consultando o modificando.
     * @param bool $removesLine Indica si el cambio reduce la cantidad de líneas del pedido original.
     *
     * @return void
     *
     * @throws ConflictHttpException Si la operación dejaría el pedido vacío o una alerta sin su medicamento.
     */
    private function ensurePurchaseCanBeRemoved(OrderItem $item, bool $removesLine): void
    {
        if ($this->items->hasAlert($item) && ! $this->items->hasAnotherItem($item, $item->medication_id)) {
            throw new ConflictHttpException(
                'This medication must stay on the order because alerts have already been sent for it.'
            );
        }

        if ($removesLine && ! $this->items->hasAnotherItem($item)) {
            throw new ConflictHttpException('An order must contain at least one medication.');
        }
    }
}
