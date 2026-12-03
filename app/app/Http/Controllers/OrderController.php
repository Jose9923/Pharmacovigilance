<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Http\Requests\OrderIndexRequest;
use App\Http\Requests\OrderRequest;
use App\Http\Requests\PatchOrderRequest;
use App\Http\Requests\ResourceIdRequest;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class OrderController extends Controller
{
    public function index(OrderIndexRequest $request, OrderService $service): JsonResponse
    {
        try {
            return ApiResponse::success($service->listOrders($request->validated()), 'Pedidos consultados');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function export(OrderIndexRequest $request, OrderService $service): BinaryFileResponse|JsonResponse
    {
        try {
            $file = $service->exportCsv($request->validated());

            return response()->download($file, 'pedidos.csv', [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Cache-Control' => 'no-store',
            ])->setPrivate();
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function store(OrderRequest $request, OrderService $service): JsonResponse
    {
        try {
            $order = $service->create($request->validated());

            return ApiResponse::success($order, 'Pedido creado', 201);
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function show(ResourceIdRequest $request, OrderService $service): JsonResponse
    {
        try {
            $order = $service->findOrFail((int) $request->validated('id'));

            return ApiResponse::success($order, 'Pedido consultado');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function update(ResourceIdRequest $resource, OrderRequest $request, OrderService $service): JsonResponse
    {
        return $this->updateOrder((int) $resource->validated('id'), $request->validated(), $service);
    }

    public function patch(ResourceIdRequest $resource, PatchOrderRequest $request, OrderService $service): JsonResponse
    {
        return $this->updateOrder((int) $resource->validated('id'), $request->validated(), $service);
    }

    private function updateOrder(int $id, array $data, OrderService $service): JsonResponse
    {
        try {
            $order = $service->update($id, $data);

            return ApiResponse::success($order, 'Pedido actualizado');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function destroy(ResourceIdRequest $request, OrderService $service): JsonResponse
    {
        try {
            $service->delete((int) $request->validated('id'));

            return ApiResponse::success(null, 'Pedido eliminado');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }
}
