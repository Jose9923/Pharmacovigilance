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

/**
 * Expone el catálogo de clientes y sus datos de contacto.
 */
class CustomerController extends Controller
{
    /**
     * Lista todos los clientes o la página solicitada.
     *
     * @param CatalogIndexRequest $request         Página y tamaño de página opcionales.
     * @param CustomerService     $customerService Servicio del catálogo de clientes.
     *
     * @return JsonResponse Catálogo completo o página de clientes.
     */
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

    /**
     * Registra los datos de contacto de un cliente.
     *
     * @param CustomerRequest $request         Nombre y datos de contacto del cliente.
     * @param CustomerService $customerService Servicio del catálogo de clientes.
     *
     * @return JsonResponse Cliente creado con estado HTTP 201.
     */
    public function store(CustomerRequest $request, CustomerService $customerService): JsonResponse
    {
        try {
            $customer = $customerService->create($request->validated());

            return ApiResponse::success($customer, 'Customer created', 201);
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Actualiza los datos de contacto mediante PUT.
     *
     * @param ResourceIdRequest $resource        Identificador validado en la URL.
     * @param CustomerRequest   $request         Nombre y datos de contacto del cliente.
     * @param CustomerService   $customerService Servicio del catálogo de clientes.
     *
     * @return JsonResponse Cliente actualizado.
     */
    public function update(
        ResourceIdRequest $resource,
        CustomerRequest $request,
        CustomerService $customerService,
    ): JsonResponse {
        return $this->updateCustomer((int) $resource->validated('id'), $request->validated(), $customerService);
    }

    /**
     * Modifica los datos de contacto incluidos en el PATCH.
     *
     * @param ResourceIdRequest    $resource        Identificador validado en la URL.
     * @param PatchCustomerRequest $request         Datos de contacto incluidos en el cambio.
     * @param CustomerService      $customerService Servicio del catálogo de clientes.
     *
     * @return JsonResponse Cliente con los cambios aplicados.
     */
    public function patch(
        ResourceIdRequest $resource,
        PatchCustomerRequest $request,
        CustomerService $customerService,
    ): JsonResponse {
        return $this->updateCustomer((int) $resource->validated('id'), $request->validated(), $customerService);
    }

    /**
     * Guarda los datos de contacto validados para PUT o PATCH.
     *
     * @param int                  $id              Identificador del cliente.
     * @param array<string, mixed> $data            Campos validados del cliente.
     * @param CustomerService      $customerService Servicio del catálogo de clientes.
     *
     * @return JsonResponse Ficha actualizada o error de la operación.
     */
    private function updateCustomer(int $id, array $data, CustomerService $customerService): JsonResponse
    {
        try {
            $customer = $customerService->update($id, $data);

            return ApiResponse::success($customer, 'Customer updated');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Elimina el cliente identificado en la ruta.
     *
     * @param ResourceIdRequest $request         Identificador validado en la URL.
     * @param CustomerService   $customerService Servicio del catálogo de clientes.
     *
     * @return JsonResponse Confirmación de la eliminación.
     */
    public function destroy(ResourceIdRequest $request, CustomerService $customerService): JsonResponse
    {
        try {
            $customerService->delete((int) $request->validated('id'));

            return ApiResponse::success(null, 'Customer deleted');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Consulta los datos de contacto de un cliente.
     *
     * @param ResourceIdRequest $request         Identificador validado en la URL.
     * @param CustomerService   $customerService Servicio del catálogo de clientes.
     *
     * @return JsonResponse Ficha del cliente solicitado.
     */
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
