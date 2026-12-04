<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Http\Requests\ExportOrdersRequest;
use App\Http\Requests\OrderIndexRequest;
use App\Http\Requests\OrderRequest;
use App\Http\Requests\PatchOrderRequest;
use App\Http\Requests\ResourceIdRequest;
use App\Http\Requests\StoreOrderRequest;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Gestiona los pedidos y la exportación de las compras visibles para el usuario.
 */
class OrderController extends Controller
{
    /**
     * Lista los pedidos visibles para el usuario con los filtros y la página solicitados.
     *
     * @param OrderIndexRequest $request Filtros de compra, estado de alerta y paginación.
     * @param OrderService      $service Servicio de pedidos y sus líneas.
     *
     * @return JsonResponse Página de pedidos y datos de paginación.
     */
    public function index(OrderIndexRequest $request, OrderService $service): JsonResponse
    {
        try {
            $orders = $service->listOrders($request->validated(), $request->user());

            return ApiResponse::success($orders, 'Orders retrieved');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Descarga las compras que coinciden con los filtros y el acceso del usuario.
     *
     * @param ExportOrdersRequest $request Filtros de pedidos y formato de descarga.
     * @param OrderService        $service Servicio de pedidos y sus líneas.
     *
     * @return BinaryFileResponse|JsonResponse Archivo orders.csv o respuesta JSON si ocurre un error.
     */
    public function export(ExportOrdersRequest $request, OrderService $service): BinaryFileResponse|JsonResponse
    {
        try {
            $filters = $request->validated();
            $file = $service->exportOrders($filters, $request->user());

            return response()->download($file, 'orders.csv', [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Cache-Control' => 'no-store',
            ])->setPrivate();
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Crea un pedido con su cliente, la fecha de compra y los medicamentos seleccionados.
     *
     * @param StoreOrderRequest $request Cliente, fecha de compra y medicamentos del pedido.
     * @param OrderService      $service Servicio de pedidos y sus líneas.
     *
     * @return JsonResponse Pedido creado con estado HTTP 201.
     */
    public function store(StoreOrderRequest $request, OrderService $service): JsonResponse
    {
        try {
            $order = $service->create($request->validated());

            return ApiResponse::success($order, 'Order created', 201);
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Consulta el detalle de un pedido al que tiene acceso el usuario.
     *
     * @param ResourceIdRequest $request Identificador validado en la URL.
     * @param OrderService      $service Servicio de pedidos y sus líneas.
     *
     * @return JsonResponse Pedido y detalle de la compra.
     */
    public function show(ResourceIdRequest $request, OrderService $service): JsonResponse
    {
        try {
            $order = $service->findOrFail((int) $request->validated('id'), $request->user());

            return ApiResponse::success($order, 'Order retrieved');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Actualiza el cliente, la fecha y los cambios de líneas del pedido mediante PUT.
     *
     * @param ResourceIdRequest $resource Identificador validado en la URL.
     * @param OrderRequest      $request  Cliente, fecha y cambios solicitados en las líneas.
     * @param OrderService      $service  Servicio de pedidos y sus líneas.
     *
     * @return JsonResponse Pedido actualizado.
     */
    public function update(ResourceIdRequest $resource, OrderRequest $request, OrderService $service): JsonResponse
    {
        return $this->updateOrder((int) $resource->validated('id'), $request->validated(), $request->user(), $service);
    }

    /**
     * Modifica los datos o las líneas del pedido incluidos en el PATCH.
     *
     * @param ResourceIdRequest $resource Identificador validado en la URL.
     * @param PatchOrderRequest $request  Campos del pedido y cambios de líneas que se desean aplicar.
     * @param OrderService      $service  Servicio de pedidos y sus líneas.
     *
     * @return JsonResponse Pedido con los cambios aplicados.
     */
    public function patch(ResourceIdRequest $resource, PatchOrderRequest $request, OrderService $service): JsonResponse
    {
        return $this->updateOrder((int) $resource->validated('id'), $request->validated(), $request->user(), $service);
    }

    /**
     * Aplica los cambios del pedido y sus líneas en nombre del usuario autenticado.
     *
     * @param int                  $id      Identificador del pedido.
     * @param array<string, mixed> $data    Campos validados del pedido.
     * @param User                 $user    Usuario autenticado que solicita el cambio.
     * @param OrderService         $service Servicio de pedidos y sus líneas.
     *
     * @return JsonResponse Pedido actualizado o error de la operación.
     */
    private function updateOrder(int $id, array $data, User $user, OrderService $service): JsonResponse
    {
        try {
            $order = $service->update($id, $data, $user);

            return ApiResponse::success($order, 'Order updated');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Solicita la eliminación del pedido identificado en la ruta.
     *
     * @param ResourceIdRequest $request Identificador validado en la URL.
     * @param OrderService      $service Servicio de pedidos y sus líneas.
     *
     * @return JsonResponse Confirmación de la eliminación.
     */
    public function destroy(ResourceIdRequest $request, OrderService $service): JsonResponse
    {
        try {
            $service->delete((int) $request->validated('id'));

            return ApiResponse::success(null, 'Order deleted');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }
}
