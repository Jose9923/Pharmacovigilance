<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Http\Requests\CatalogIndexRequest;
use App\Http\Requests\MedicationRequest;
use App\Http\Requests\PatchMedicationRequest;
use App\Http\Requests\ResourceIdRequest;
use App\Http\Requests\SearchByLotRequest;
use App\Services\MedicationService;
use Illuminate\Http\JsonResponse;
use Throwable;

/**
 * Expone el catálogo de medicamentos y la búsqueda por lote.
 */
class MedicationController extends Controller
{
    /**
     * Lista todos los medicamentos o la página solicitada.
     *
     * @param CatalogIndexRequest $request           Página y tamaño de página opcionales.
     * @param MedicationService   $medicationService Servicio del catálogo de medicamentos.
     *
     * @return JsonResponse Catálogo completo o página de medicamentos.
     */
    public function index(CatalogIndexRequest $request, MedicationService $medicationService): JsonResponse
    {
        try {
            $medications = $request->validated() === []
                ? $medicationService->all()
                : $medicationService->paginate($request->integer('page', 1), $request->integer('per_page', 15));

            return ApiResponse::success($medications, 'Medications retrieved');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Registra un medicamento y su lote.
     *
     * @param MedicationRequest $request           Nombre y lote validados del medicamento.
     * @param MedicationService $medicationService Servicio del catálogo de medicamentos.
     *
     * @return JsonResponse Medicamento creado con estado HTTP 201.
     */
    public function store(MedicationRequest $request, MedicationService $medicationService): JsonResponse
    {
        try {
            $medication = $medicationService->create($request->validated());

            return ApiResponse::success($medication, 'Medication created', 201);
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Consulta la ficha de un medicamento del catálogo.
     *
     * @param ResourceIdRequest $request           Identificador validado en la URL.
     * @param MedicationService $medicationService Servicio del catálogo de medicamentos.
     *
     * @return JsonResponse Medicamento solicitado.
     */
    public function show(ResourceIdRequest $request, MedicationService $medicationService): JsonResponse
    {
        try {
            $medication = $medicationService->findOrFail((int) $request->validated('id'));

            return ApiResponse::success($medication, 'Medication retrieved');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Actualiza el nombre y el lote del medicamento mediante PUT.
     *
     * @param ResourceIdRequest $resource          Identificador validado en la URL.
     * @param MedicationRequest $request           Nombre y lote validados del medicamento.
     * @param MedicationService $medicationService Servicio del catálogo de medicamentos.
     *
     * @return JsonResponse Medicamento actualizado.
     */
    public function update(
        ResourceIdRequest $resource,
        MedicationRequest $request,
        MedicationService $medicationService,
    ): JsonResponse {
        return $this->updateMedication((int) $resource->validated('id'), $request->validated(), $medicationService);
    }

    /**
     * Modifica los datos del medicamento incluidos en el PATCH.
     *
     * @param ResourceIdRequest      $resource          Identificador validado en la URL.
     * @param PatchMedicationRequest $request           Cambios validados del medicamento.
     * @param MedicationService      $medicationService Servicio del catálogo de medicamentos.
     *
     * @return JsonResponse Medicamento con los cambios aplicados.
     */
    public function patch(
        ResourceIdRequest $resource,
        PatchMedicationRequest $request,
        MedicationService $medicationService,
    ): JsonResponse {
        return $this->updateMedication((int) $resource->validated('id'), $request->validated(), $medicationService);
    }

    /**
     * Guarda los cambios validados del medicamento para PUT o PATCH.
     *
     * @param int                  $id                Identificador del medicamento.
     * @param array<string, mixed> $data              Campos validados del medicamento.
     * @param MedicationService    $medicationService Servicio del catálogo de medicamentos.
     *
     * @return JsonResponse Ficha del medicamento o error de la operación.
     */
    private function updateMedication(int $id, array $data, MedicationService $medicationService): JsonResponse
    {
        try {
            $medication = $medicationService->update($id, $data);

            return ApiResponse::success($medication, 'Medication updated');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Elimina el medicamento identificado en la ruta.
     *
     * @param ResourceIdRequest $request           Identificador validado en la URL.
     * @param MedicationService $medicationService Servicio del catálogo de medicamentos.
     *
     * @return JsonResponse Confirmación de la eliminación.
     */
    public function destroy(ResourceIdRequest $request, MedicationService $medicationService): JsonResponse
    {
        try {
            $medicationService->delete((int) $request->validated('id'));

            return ApiResponse::success(null, 'Medication deleted');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Busca medicamentos de los lotes seleccionados con pedidos en el intervalo de compra.
     *
     * @param SearchByLotRequest $request           Lotes e intervalo de fechas de compra.
     * @param MedicationService  $medicationService Servicio del catálogo de medicamentos.
     *
     * @return JsonResponse Medicamentos vendidos que cumplen los filtros.
     */
    public function search(SearchByLotRequest $request, MedicationService $medicationService): JsonResponse
    {
        try {
            $medications = $medicationService->searchByLot($request->validated());

            return ApiResponse::success($medications, 'Medication search completed');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }
}
