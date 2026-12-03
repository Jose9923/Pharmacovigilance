<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Http\Requests\OrderItemRequest;
use App\Http\Requests\PatchOrderItemRequest;
use App\Http\Requests\ResourceIdRequest;
use App\Services\OrderItemService;
use Illuminate\Http\JsonResponse;
use Throwable;

class OrderItemController extends Controller
{
    public function index(OrderItemService $service): JsonResponse
    {
        try {
            return ApiResponse::success($service->all(), 'Ítems de pedido consultados');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function store(OrderItemRequest $request, OrderItemService $service): JsonResponse
    {
        try {
            $orderItem = $service->create($request->validated());

            return ApiResponse::success($orderItem, 'Ítem de pedido creado', 201);
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function show(ResourceIdRequest $request, OrderItemService $service): JsonResponse
    {
        try {
            $orderItem = $service->findOrFail((int) $request->validated('id'));

            return ApiResponse::success($orderItem, 'Ítem de pedido consultado');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function update(ResourceIdRequest $resource, OrderItemRequest $request, OrderItemService $service): JsonResponse
    {
        return $this->updateOrderItem((int) $resource->validated('id'), $request->validated(), $service);
    }

    public function patch(ResourceIdRequest $resource, PatchOrderItemRequest $request, OrderItemService $service): JsonResponse
    {
        return $this->updateOrderItem((int) $resource->validated('id'), $request->validated(), $service);
    }

    private function updateOrderItem(int $id, array $data, OrderItemService $service): JsonResponse
    {
        try {
            $orderItem = $service->update($id, $data);

            return ApiResponse::success($orderItem, 'Ítem de pedido actualizado');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function destroy(ResourceIdRequest $request, OrderItemService $service): JsonResponse
    {
        try {
            $service->delete((int) $request->validated('id'));

            return ApiResponse::success(null, 'Ítem de pedido eliminado');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }
}
