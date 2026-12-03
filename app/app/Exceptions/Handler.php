<?php

namespace App\Exceptions;

use Throwable;
use App\Helpers\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class Handler extends ExceptionHandler
{
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    public function register(): void
    {
        $this->renderable(function (Throwable $e, Request $request) {

            if (!$request->is('api', 'api/*') && !$request->expectsJson()) {
                return null;
            }

            if ($e instanceof HttpResponseException) {
                return $e->getResponse();
            }

            if ($e instanceof ValidationException) {
                return ApiResponse::error(
                    'Error de validación',
                    $e->status,
                    $e->errors()
                );
            }

            if ($e instanceof AuthenticationException) {
                return ApiResponse::error(
                    'Usuario no autenticado',
                    401
                );
            }

            if ($e instanceof HttpExceptionInterface) {

                $code = $e->getStatusCode();

                $messages = [
                    400 => 'Solicitud incorrecta',
                    403 => 'Acceso denegado',
                    404 => 'Recurso no encontrado',
                    405 => 'Método HTTP no permitido',
                    419 => 'Sesión expirada',
                    429 => 'Demasiadas solicitudes',
                    500 => 'Error interno del servidor',
                    503 => 'Servicio no disponible',
                ];

                return ApiResponse::error(
                    $messages[$code] ?? 'Error HTTP',
                    $code
                )->withHeaders($e->getHeaders());
            }

            return ApiResponse::error(
                'Error interno del servidor',
                500,
                config('app.debug') ? [
                    'exception' => get_class($e),
                    'message' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ] : null
            );
        });
    }
}