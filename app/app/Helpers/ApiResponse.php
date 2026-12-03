<?php

namespace App\Helpers;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

class ApiResponse
{
    /**
     * Retorna una respuesta JSON exitosa.
     *
     * @param  mixed  $data  Datos de la operación.
     * @param  string  $message  Mensaje de la operación.
     * @param  int  $code  Código HTTP.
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
     * Retorna una respuesta JSON de error.
     *
     * @param  string  $message  Mensaje de error.
     * @param  int  $code  Código HTTP.
     * @param  mixed|null  $errors  Detalles del error.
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
