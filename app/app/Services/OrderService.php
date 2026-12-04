<?php

namespace App\Services;

use App\Exports\OrdersExport;
use App\Models\Order;
use App\Models\User;
use App\Repositories\OrderRepository;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SplTempFileObject;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

/**
 * Gestiona los pedidos, sus medicamentos y la exportación de las compras visibles.
 */
class OrderService
{
    /**
     * Conecta la consulta de pedidos con el generador de archivos CSV.
     *
     * @param OrderRepository $orders Repositorio de pedidos y sus estados de alerta.
     * @param OrdersExport $export Generador del archivo CSV de pedidos.
     */
    public function __construct(private readonly OrderRepository $orders, private OrdersExport $export)
    {
    }

    /**
     * Guarda el pedido y sus medicamentos en una sola transacción.
     *
     * @param array{customer_id: int, purchase_date: string, medication_ids: list<int>} $data Compra validada.
     *
     * @return Order
     */
    public function create(array $data): Order
    {
        DB::beginTransaction();

        try {
            $order = $this->orders->create($data);
            $order->refresh();
            DB::commit();

            return $order;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    /**
     * Lista los pedidos que el usuario puede consultar con los filtros de la bandeja.
     *
     * @param array<string, mixed> $filters Lotes, fechas y estado de alerta según la consulta.
     * @param User $viewer Usuario que consulta la bandeja o la exportación.
     *
     * @return LengthAwarePaginator<int, Order>
     *
     * @throws AuthorizationException Si una cuenta de cliente intenta filtrar por estado de alerta.
     */
    public function listOrders(array $filters, User $viewer): LengthAwarePaginator
    {
        return $this->orders->paginate($filters, $this->purchaseDateRange($filters), $viewer);
    }

    /**
     * Genera el CSV de las compras visibles que coinciden con los filtros.
     *
     * @param array<string, mixed> $filters Lotes, fechas y estado de alerta según la consulta.
     * @param User $viewer Usuario que consulta la bandeja o la exportación.
     *
     * @return SplTempFileObject
     *
     * @throws AuthorizationException Si una cuenta de cliente intenta filtrar por estado de alerta.
     */
    public function exportOrders(array $filters, User $viewer): SplTempFileObject
    {
        DB::beginTransaction();

        try {
            $orders = $this->orders->forExport($filters, $this->purchaseDateRange($filters), $viewer);
            $file = $this->export->csv($orders);

            DB::commit();

            return $file;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    /**
     * Calcula el periodo de compra cuando la búsqueda incluye lotes.
     *
     * @param array<string, mixed> $filters Lotes, fechas y estado de alerta según la consulta.
     *
     * @return PurchaseDateRange|null Periodo calculado para la búsqueda por lotes.
     */
    private function purchaseDateRange(array $filters): ?PurchaseDateRange
    {
        if (isset($filters['lot']) || isset($filters['lots'])) {
            return PurchaseDateRange::fromFilters($filters);
        }

        return null;
    }

    /**
     * Obtiene un pedido visible para el usuario con su cliente y sus medicamentos.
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
        return $this->orders->findOrFail($id, $viewer);
    }

    /**
     * Modifica el pedido y sus líneas, preservando el destinatario de las alertas ya enviadas.
     *
     * @param int $id Identificador del pedido.
     * @param array<string, mixed> $data Campos de cabecera y medicamentos indicados.
     * @param User $user Usuario que solicita los cambios en las líneas.
     *
     * @return Order
     *
     * @throws AuthorizationException Si el usuario intenta quitar líneas sin el permiso correspondiente.
     * @throws ValidationException Si la selección contiene líneas ajenas o repetidas.
     * @throws ConflictHttpException Si el cambio altera un envío registrado o deja el pedido vacío.
     */
    public function update(int $id, array $data, User $user): Order
    {
        DB::beginTransaction();

        try {
            $order = $this->orders->lockForUpdate($id);
            if (
                isset($data['customer_id']) && (int) $data['customer_id'] !== (int) $order->customer_id
                && $this->orders->hasAlerts($order)
            ) {
                throw new ConflictHttpException(
                    'The customer cannot be changed because alerts for this order '
                    . 'have already been sent to the current customer.'
                );
            }

            $this->updateItems($order, $data['items'] ?? [], $data['removed_item_ids'] ?? [], $user);
            unset($data['items'], $data['removed_item_ids']);
            $order = $this->orders->updateLockedOrder($order, $data);
            $this->orders->refreshAlertStatuses([$order->id]);
            $order->refresh();
            DB::commit();

            return $order;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    /**
     * Valida permisos y pertenencia de las líneas antes de comprobar el contenido final del pedido.
     *
     * @param Order $order Pedido al que pertenecen las líneas o alertas.
     * @param list<array{id?: int, medication_id: int}> $items Líneas que se deben crear o actualizar.
     * @param list<int> $removedIds Identificadores de las líneas que deben eliminarse.
     * @param User $user Usuario que solicita los cambios en las líneas.
     *
     * @return void
     *
     * @throws AuthorizationException Si el usuario no tiene permiso para eliminar líneas.
     * @throws ValidationException Si se repiten líneas o pertenecen a otro pedido.
     * @throws ConflictHttpException Si el pedido queda vacío o alguna alerta pierde su medicamento.
     */
    private function updateItems(Order $order, array $items, array $removedIds, User $user): void
    {
        if ($removedIds !== [] && ! in_array('operations.delete', $user->permissions(), true)) {
            throw new AuthorizationException('You do not have permission to remove order lines.');
        }

        $existingIds = array_merge(array_column($items, 'id'), $removedIds);
        if ($existingIds !== [] && $this->orders->countMatchingItems($order, $existingIds) !== count($existingIds)) {
            throw ValidationException::withMessages(['items' => 'Select distinct lines belonging to this order.']);
        }

        $this->orders->applyItemChanges($order, $items, $removedIds);
        if (! $this->orders->hasItems($order)) {
            throw new ConflictHttpException('An order must contain at least one medication.');
        }
        if ($existingIds !== [] && $this->orders->hasAlertWithoutMedication($order)) {
            throw new ConflictHttpException('Medications with sent alerts must stay on this order.');
        }
    }

    /**
     * Elimina el pedido y sus líneas cuando carece de alertas registradas.
     *
     * @param int $id Identificador del pedido.
     *
     * @return void
     *
     * @throws ConflictHttpException Si existen alertas registradas para el pedido.
     */
    public function delete(int $id): void
    {
        DB::beginTransaction();

        try {
            $order = $this->orders->lockForUpdate($id);
            if ($this->orders->hasAlerts($order)) {
                throw new ConflictHttpException('This order cannot be deleted because it has recorded alerts.');
            }

            $this->orders->delete($order);
            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }
}
