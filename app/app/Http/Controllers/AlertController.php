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
            return ApiResponse::success($alerts->all(), 'Alert history retrieved');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function store(AlertRequest $request, AlertService $alerts): JsonResponse
    {
        try {
            $alert = $alerts->create($request->user()->id, $request->validated());

            return ApiResponse::success($alert, 'Alert recorded', 201);
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function show(ResourceIdRequest $request, AlertService $alerts): JsonResponse
    {
        try {
            return ApiResponse::success($alerts->findOrFail((int) $request->validated('id')), 'Alert retrieved');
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

            return ApiResponse::success($alert, 'Alert updated');
        } catch (Throwable $exception) {
            return $this->crudError($exception);
        }
    }

    public function destroy(ResourceIdRequest $request, AlertService $alerts): JsonResponse
    {
        try {
            $alerts->delete((int) $request->validated('id'));

            return ApiResponse::success(null, 'Alert deleted');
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
                return ApiResponse::success($result, 'Some alerts could not be sent. Check the result for each delivery channel.', 207);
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

            return ApiResponse::error('SMS delivery requires a phone number with an international calling code', 422, $result);
        } catch (Throwable $exception) {
            return $this->crudError($exception, notFoundMessage: 'Customer not found');
        }
    }
}
