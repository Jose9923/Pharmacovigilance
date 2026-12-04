<?php

namespace App\Helpers;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

/**
 * Construye el formato JSON que comparten las respuestas de la API.
 */
class ApiResponse
{
    /**
     * Entrega los datos de la operación e incluye los totales si recibe una página de resultados.
     *
     * @param mixed $data Resultado de la operación o página del listado.
     * @param string $message Mensaje para el consumidor de la API.
     * @param int $code Código de estado HTTP.
     *
     * @return JsonResponse
     */
    public static function success(
        $data = null,
        string $message = 'Operation completed successfully',
        int $code = 200
    ): JsonResponse {
        $response = [
            'success' => true,
            'code' => $code,
            'message' => $message,
            'data' => $data,
            'errors' => null,
        ];

        if ($data instanceof LengthAwarePaginator) {
            $response['data'] = $data->items();
            $response['pagination'] = [
                'current_page' => $data->currentPage(),
                'last_page' => $data->lastPage(),
                'per_page' => $data->perPage(),
                'total' => $data->total(),
            ];
        }

        return response()->json($response, $code);
    }

    /**
     * Devuelve el motivo del fallo y los detalles de validación cuando están disponibles.
     *
     * @param string $message Mensaje de error para el consumidor de la API.
     * @param int $code Código de estado HTTP.
     * @param mixed $errors Detalles del fallo o errores por campo.
     *
     * @return JsonResponse
     */
    public static function error(
        string $message = 'Internal server error',
        int $code = 500,
        $errors = null
    ): JsonResponse {
        return response()->json([
            'success' => false,
            'code' => $code,
            'message' => $message,
            'data' => null,
            'errors' => $errors,
        ], $code);
    }
}
