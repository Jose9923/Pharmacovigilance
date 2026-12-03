<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Http\Requests\CatalogIndexRequest;
use App\Http\Requests\CustomerRequest;
use App\Http\Requests\PatchCustomerRequest;
use App\Http\Requests\ResourceIdRequest;
use App\Services\CustomerService;
use Illuminate\Http\JsonResponse;
use Throwable;

class CustomerController extends Controller
{
    public function index(CatalogIndexRequest $request, CustomerService $customerService): JsonResponse
    {
        try {
            $customers = $request->validated() === []
                ? $customerService->all()
                : $customerService->paginate($request->integer('page', 1), $request->integer('per_page', 15));

            return ApiResponse::success($customers, 'Customers retrieved');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function store(CustomerRequest $request, CustomerService $customerService): JsonResponse
    {
        try {
            $customer = $customerService->create($request->validated());

            return ApiResponse::success($customer, 'Customer created', 201);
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

            return ApiResponse::success($customer, 'Customer updated');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function destroy(ResourceIdRequest $request, CustomerService $customerService): JsonResponse
    {
        try {
            $customerService->delete((int) $request->validated('id'));

            return ApiResponse::success(null, 'Customer deleted');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function show(ResourceIdRequest $request, CustomerService $customerService): JsonResponse
    {
        try {
            $customer = $customerService->findOrFail((int) $request->validated('id'));

            return ApiResponse::success($customer, 'Customer retrieved');
        } catch (Throwable $exception) {
            return $this->crudError($exception, notFoundMessage: 'Customer not found');
        }
    }
}
