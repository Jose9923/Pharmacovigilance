<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Http\Requests\CustomerRequest;
use App\Http\Requests\PatchCustomerRequest;
use App\Http\Requests\ResourceIdRequest;
use App\Services\CustomerService;
use Illuminate\Http\JsonResponse;
use Throwable;

class CustomerController extends Controller
{
    public function index(CustomerService $customerService): JsonResponse
    {
        try {
            $customers = $customerService->all();

            return ApiResponse::success($customers, 'Clientes consultados');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function store(CustomerRequest $request, CustomerService $customerService): JsonResponse
    {
        try {
            $customer = $customerService->create($request->validated());

            return ApiResponse::success($customer, 'Cliente creado', 201);
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function update(ResourceIdRequest $resource, CustomerRequest $request, CustomerService $customerService): JsonResponse
    {
        return $this->updateCustomer((int) $resource->validated('id'), $request->validated(), $customerService);
    }

    public function patch(ResourceIdRequest $resource, PatchCustomerRequest $request, CustomerService $customerService): JsonResponse
    {
        return $this->updateCustomer((int) $resource->validated('id'), $request->validated(), $customerService);
    }

    private function updateCustomer(int $id, array $data, CustomerService $customerService): JsonResponse
    {
        try {
            $customer = $customerService->update($id, $data);

            return ApiResponse::success($customer, 'Cliente actualizado');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function destroy(ResourceIdRequest $request, CustomerService $customerService): JsonResponse
    {
        try {
            $customerService->delete((int) $request->validated('id'));

            return ApiResponse::success(null, 'Cliente eliminado');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function show(ResourceIdRequest $request, CustomerService $customerService): JsonResponse
    {
        try {
            $customer = $customerService->findOrFail((int) $request->validated('id'));

            return ApiResponse::success($customer, 'Cliente consultado');
        } catch (Throwable $exception) {
            return $this->crudError($exception, notFoundMessage: 'Cliente no encontrado');
        }
    }
}
