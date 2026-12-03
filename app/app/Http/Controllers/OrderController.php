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

class OrderController extends Controller
{
    public function index(OrderIndexRequest $request, OrderService $service): JsonResponse
    {
        try {
            $orders = $service->listOrders($request->validated(), $request->user());

            return ApiResponse::success($orders, 'Orders retrieved');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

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

    public function store(StoreOrderRequest $request, OrderService $service): JsonResponse
    {
        try {
            $order = $service->create($request->validated());

            return ApiResponse::success($order, 'Order created', 201);
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function show(ResourceIdRequest $request, OrderService $service): JsonResponse
    {
        try {
            $order = $service->findOrFail((int) $request->validated('id'), $request->user());

            return ApiResponse::success($order, 'Order retrieved');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function update(ResourceIdRequest $resource, OrderRequest $request, OrderService $service): JsonResponse
    {
        return $this->updateOrder((int) $resource->validated('id'), $request->validated(), $request->user(), $service);
    }

    public function patch(ResourceIdRequest $resource, PatchOrderRequest $request, OrderService $service): JsonResponse
    {
        return $this->updateOrder((int) $resource->validated('id'), $request->validated(), $request->user(), $service);
    }

    private function updateOrder(int $id, array $data, User $user, OrderService $service): JsonResponse
    {
        try {
            $order = $service->update($id, $data, $user);

            return ApiResponse::success($order, 'Order updated');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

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
