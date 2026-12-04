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

/**
 * Gestiona el historial de alertas y el envío de avisos por lote.
 */
class AlertController extends Controller
{
    /**
     * Consulta el historial de entregas registradas.
     *
     * @param AlertService $alerts Servicio de historial y envío de alertas.
     *
     * @return JsonResponse Registros del historial de alertas.
     */
    public function index(AlertService $alerts): JsonResponse
    {
        try {
            return ApiResponse::success($alerts->all(), 'Alert history retrieved');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Registra una entrega en el historial a nombre del usuario autenticado.
     *
     * @param AlertRequest $request Pedido, medicamento y fecha de envío validados.
     * @param AlertService $alerts  Servicio de historial y envío de alertas.
     *
     * @return JsonResponse Registro creado con estado HTTP 201.
     */
    public function store(AlertRequest $request, AlertService $alerts): JsonResponse
    {
        try {
            $alert = $alerts->create($request->user()->id, $request->validated());

            return ApiResponse::success($alert, 'Alert recorded', 201);
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Consulta una entrega del historial por su identificador.
     *
     * @param ResourceIdRequest $request Identificador validado en la URL.
     * @param AlertService      $alerts  Servicio de historial y envío de alertas.
     *
     * @return JsonResponse Registro de la entrega solicitada.
     */
    public function show(ResourceIdRequest $request, AlertService $alerts): JsonResponse
    {
        try {
            return ApiResponse::success($alerts->findOrFail((int) $request->validated('id')), 'Alert retrieved');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Actualiza el pedido, el medicamento y la fecha de una entrega mediante PUT.
     *
     * @param ResourceIdRequest $resource Identificador validado en la URL.
     * @param AlertRequest      $request  Pedido, medicamento y fecha de envío validados.
     * @param AlertService      $alerts   Servicio de historial y envío de alertas.
     *
     * @return JsonResponse Entrega actualizada.
     */
    public function update(ResourceIdRequest $resource, AlertRequest $request, AlertService $alerts): JsonResponse
    {
        return $this->updateAlert((int) $resource->validated('id'), $request->validated(), $alerts);
    }

    /**
     * Modifica los campos indicados de una entrega mediante PATCH.
     *
     * @param ResourceIdRequest $resource Identificador validado en la URL.
     * @param PatchAlertRequest $request  Cambios validados del registro de entrega.
     * @param AlertService      $alerts   Servicio de historial y envío de alertas.
     *
     * @return JsonResponse Entrega con los cambios aplicados.
     */
    public function patch(ResourceIdRequest $resource, PatchAlertRequest $request, AlertService $alerts): JsonResponse
    {
        return $this->updateAlert((int) $resource->validated('id'), $request->validated(), $alerts);
    }

    /**
     * Aplica al historial los cambios validados para PUT o PATCH.
     *
     * @param int                  $id     Identificador del registro de entrega.
     * @param array<string, mixed> $data   Campos validados del registro de entrega.
     * @param AlertService         $alerts Servicio de historial y envío de alertas.
     *
     * @return JsonResponse Entrega actualizada o error de la operación.
     */
    private function updateAlert(int $id, array $data, AlertService $alerts): JsonResponse
    {
        try {
            $alert = $alerts->update($id, $data);

            return ApiResponse::success($alert, 'Alert updated');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Elimina una entrega del historial de alertas.
     *
     * @param ResourceIdRequest $request Identificador validado en la URL.
     * @param AlertService      $alerts  Servicio de historial y envío de alertas.
     *
     * @return JsonResponse Confirmación de la eliminación.
     */
    public function destroy(ResourceIdRequest $request, AlertService $alerts): JsonResponse
    {
        try {
            $alerts->delete((int) $request->validated('id'));

            return ApiResponse::success(null, 'Alert deleted');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    /**
     * Encola los correos y solicita los SMS para las compras seleccionadas.
     *
     * @param SendAlertRequest $request      Lote, pedidos, canales y contenido que se enviará.
     * @param AlertService     $alertService Servicio de historial y envío de alertas.
     *
     * @return JsonResponse Resultado por cliente y canal. HTTP 202 indica correos en cola y 207 un fallo parcial.
     */
    public function send(SendAlertRequest $request, AlertService $alertService): JsonResponse
    {
        try {
            $data = $request->validated();
            $result = $alertService->send(
                $request->user()->id,
                $data['lot'],
                array_map('intval', $data['order_ids']),
                $data['channels'] ?? ['email'],
                $data['subject'] ?? null,
                $data['body'] ?? null,
                $request->safe()->only(['start_date', 'end_date']),
            );

            if ($result['failed_customers'] === 0) {
                if ($result['queued_customers'] > 0) {
                    return ApiResponse::success($result, 'Alert emails queued for delivery', 202);
                }

                return ApiResponse::success($result, 'Alert request processed');
            }

            if ($result['sent_customers'] > 0 || $result['queued_customers'] > 0) {
                return ApiResponse::success(
                    $result,
                    'Some alerts could not be sent. Check the result for each delivery channel.',
                    207,
                );
            }

            $statuses = array_column($result['deliveries'], 'status');
            if (in_array('queue_failed', $statuses, true)) {
                return ApiResponse::error('The email could not be added to the queue', 503, $result);
            }
            if (in_array('failed', $statuses, true)) {
                return ApiResponse::error('The provider did not confirm that it accepted the alert', 502, $result);
            }
            if (in_array('not_configured', $statuses, true)) {
                return ApiResponse::error('The SMS provider has not been configured', 503, $result);
            }

            return ApiResponse::error(
                'SMS delivery requires a phone number with an international calling code',
                422,
                $result,
            );
        } catch (Throwable $exception) {
            return $this->crudError($exception, notFoundMessage: 'Customer not found');
        }
    }
}
