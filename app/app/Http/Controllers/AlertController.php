<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Http\Requests\AlertRequest;
use App\Http\Requests\PatchAlertRequest;
use App\Http\Requests\ResourceIdRequest;
use App\Http\Requests\SendAlertRequest;
use App\Services\AlertService;
use Illuminate\Http\JsonResponse;
use Throwable;

class AlertController extends Controller
{
    public function index(AlertService $alerts): JsonResponse
    {
        try {
            return ApiResponse::success($alerts->all(), 'Historial de alertas consultado');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function store(AlertRequest $request, AlertService $alerts): JsonResponse
    {
        try {
            $alert = $alerts->create($request->user()->id, $request->validated());

            return ApiResponse::success($alert, 'Alerta registrada', 201);
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function show(ResourceIdRequest $request, AlertService $alerts): JsonResponse
    {
        try {
            return ApiResponse::success($alerts->findOrFail((int) $request->validated('id')), 'Alerta consultada');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function update(ResourceIdRequest $resource, AlertRequest $request, AlertService $alerts): JsonResponse
    {
        return $this->updateAlert((int) $resource->validated('id'), $request->validated(), $alerts);
    }

    public function patch(ResourceIdRequest $resource, PatchAlertRequest $request, AlertService $alerts): JsonResponse
    {
        return $this->updateAlert((int) $resource->validated('id'), $request->validated(), $alerts);
    }

    private function updateAlert(int $id, array $data, AlertService $alerts): JsonResponse
    {
        try {
            $alert = $alerts->update($id, $data);

            return ApiResponse::success($alert, 'Alerta actualizada');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function destroy(ResourceIdRequest $request, AlertService $alerts): JsonResponse
    {
        try {
            $alerts->delete((int) $request->validated('id'));

            return ApiResponse::success(null, 'Alerta eliminada');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function send(SendAlertRequest $request, AlertService $alertService): JsonResponse
    {
        try {
            $data = $request->validated();
            $result = $alertService->send(
                $request->user()->id,
                $data['lot'],
                array_map('intval', $data['order_ids']),
            );

            return ApiResponse::success($result, 'Solicitud de alerta procesada');
        } catch (Throwable $exception) {
            return $this->crudError($exception, notFoundMessage: 'Cliente no encontrado');
        }
    }
}
