<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Http\Requests\OrderItemRequest;
use App\Http\Requests\PatchOrderItemRequest;
use App\Http\Requests\ResourceIdRequest;
use App\Services\OrderItemService;
use Illuminate\Http\JsonResponse;
use Throwable;

/**
 * Gestiona las líneas que asocian medicamentos con pedidos.
 */
class OrderItemController extends Controller
{
    /**
     * Lista las líneas de medicamentos registradas en los pedidos.
     *
     * @param OrderItemService $service Servicio de líneas de pedido.
     *
     * @return JsonResponse Líneas de pedido registradas.
     */
    public function index(OrderItemService $service): JsonResponse
    {
        try {
            return ApiResponse::success($service->all(), 'Order items retrieved');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Añade una línea de medicamento a un pedido existente.
     *
     * @param OrderItemRequest $request Pedido y medicamento existentes para esta línea.
     * @param OrderItemService $service Servicio de líneas de pedido.
     *
     * @return JsonResponse Línea creada con estado HTTP 201.
     */
    public function store(OrderItemRequest $request, OrderItemService $service): JsonResponse
    {
        try {
            $orderItem = $service->create($request->validated());

            return ApiResponse::success($orderItem, 'Order item created', 201);
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Consulta una línea individual de un pedido.
     *
     * @param ResourceIdRequest $request Identificador validado en la URL.
     * @param OrderItemService  $service Servicio de líneas de pedido.
     *
     * @return JsonResponse Línea de pedido solicitada.
     */
    public function show(ResourceIdRequest $request, OrderItemService $service): JsonResponse
    {
        try {
            $orderItem = $service->findOrFail((int) $request->validated('id'));

            return ApiResponse::success($orderItem, 'Order item retrieved');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Actualiza el pedido y el medicamento de una línea mediante PUT.
     *
     * @param ResourceIdRequest $resource Identificador validado en la URL.
     * @param OrderItemRequest  $request  Pedido y medicamento existentes para esta línea.
     * @param OrderItemService  $service  Servicio de líneas de pedido.
     *
     * @return JsonResponse Línea actualizada.
     */
    public function update(
        ResourceIdRequest $resource,
        OrderItemRequest $request,
        OrderItemService $service,
    ): JsonResponse {
        return $this->updateOrderItem((int) $resource->validated('id'), $request->validated(), $service);
    }

    /**
     * Modifica los campos de la línea incluidos en el PATCH.
     *
     * @param ResourceIdRequest     $resource Identificador validado en la URL.
     * @param PatchOrderItemRequest $request  Cambios validados de la línea.
     * @param OrderItemService      $service  Servicio de líneas de pedido.
     *
     * @return JsonResponse Línea con los cambios aplicados.
     */
    public function patch(
        ResourceIdRequest $resource,
        PatchOrderItemRequest $request,
        OrderItemService $service,
    ): JsonResponse {
        return $this->updateOrderItem((int) $resource->validated('id'), $request->validated(), $service);
    }

    /**
     * Guarda los cambios validados de la línea para PUT o PATCH.
     *
     * @param int                  $id      Identificador de la línea de pedido.
     * @param array<string, mixed> $data    Campos validados de la línea de pedido.
     * @param OrderItemService     $service Servicio de líneas de pedido.
     *
     * @return JsonResponse Línea actualizada o error de la operación.
     */
    private function updateOrderItem(int $id, array $data, OrderItemService $service): JsonResponse
    {
        try {
            $orderItem = $service->update($id, $data);

            return ApiResponse::success($orderItem, 'Order item updated');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Solicita la eliminación de una línea del pedido.
     *
     * @param ResourceIdRequest $request Identificador validado en la URL.
     * @param OrderItemService  $service Servicio de líneas de pedido.
     *
     * @return JsonResponse Confirmación de la eliminación.
     */
    public function destroy(ResourceIdRequest $request, OrderItemService $service): JsonResponse
    {
        try {
            $service->delete((int) $request->validated('id'));

            return ApiResponse::success(null, 'Order item deleted');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }
}
