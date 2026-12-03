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

class MedicationController extends Controller
{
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

    public function store(MedicationRequest $request, MedicationService $medicationService): JsonResponse
    {
        try {
            $medication = $medicationService->create($request->validated());

            return ApiResponse::success($medication, 'Medication created', 201);
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function show(ResourceIdRequest $request, MedicationService $medicationService): JsonResponse
    {
        try {
            $medication = $medicationService->findOrFail((int) $request->validated('id'));

            return ApiResponse::success($medication, 'Medication retrieved');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function update(ResourceIdRequest $resource, MedicationRequest $request, MedicationService $medicationService): JsonResponse
    {
        return $this->updateMedication((int) $resource->validated('id'), $request->validated(), $medicationService);
    }

    public function patch(ResourceIdRequest $resource, PatchMedicationRequest $request, MedicationService $medicationService): JsonResponse
    {
        return $this->updateMedication((int) $resource->validated('id'), $request->validated(), $medicationService);
    }

    private function updateMedication(int $id, array $data, MedicationService $medicationService): JsonResponse
    {
        try {
            $medication = $medicationService->update($id, $data);

            return ApiResponse::success($medication, 'Medication updated');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function destroy(ResourceIdRequest $request, MedicationService $medicationService): JsonResponse
    {
        try {
            $medicationService->delete((int) $request->validated('id'));

            return ApiResponse::success(null, 'Medication deleted');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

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
