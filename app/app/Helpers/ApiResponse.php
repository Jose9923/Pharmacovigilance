<?php

namespace App\Helpers;

use Illuminate\Http\JsonResponse;

class ApiResponse
{
    /**
     * Retorna una respuesta JSON exitosa.
     *
     * @param mixed  $data    Datos de la operación.
     * @param string $message Mensaje de la operación.
     * @param int    $code    Código HTTP.
     *
     * @return JsonResponse
     */
    public static function success(
        $data = null,
        string $message = 'Operación exitosa',
        int $code = 200
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'code'    => $code,
            'message' => $message,
            'data'    => $data,
            'errors'  => null,
        ], $code);
    }

    /**
     * Retorna una respuesta JSON de error.
     *
     * @param string     $message Mensaje de error.
     * @param int        $code    Código HTTP.
     * @param mixed|null $errors  Detalles del error.
     *
     * @return JsonResponse
     */
    public static function error(
        string $message = 'Error interno del servidor',
        int $code = 500,
        $errors = null
    ): JsonResponse {
        return response()->json([
            'success' => false,
            'code'    => $code,
            'message' => $message,
            'data'    => null,
            'errors'  => $errors,
        ], $code);
    }
}
