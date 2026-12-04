<?php

namespace App\Exceptions;

use App\Helpers\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Define respuestas JSON para errores de validación, autenticación y peticiones HTTP.
 */
class Handler extends ExceptionHandler
{
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Registra el tratamiento de excepciones para rutas de API y solicitudes que esperan JSON.
     *
     * @return void
     */
    public function register(): void
    {
        $this->renderable(function (Throwable $e, Request $request) {

            if (! $request->is('api', 'api/*') && ! $request->expectsJson()) {
                return null;
            }

            if ($e instanceof HttpResponseException) {
                return $e->getResponse();
            }

            if ($e instanceof ValidationException) {
                return ApiResponse::error(
                    'Validation failed',
                    $e->status,
                    $e->errors()
                );
            }

            if ($e instanceof AuthenticationException) {
                return ApiResponse::error(
                    'Authentication required',
                    401
                );
            }

            if ($e instanceof HttpExceptionInterface) {
                $code = $e->getStatusCode();

                $messages = [
                    400 => 'Bad request',
                    403 => 'Access denied',
                    404 => 'Resource not found',
                    405 => 'HTTP method not allowed',
                    419 => 'Session expired',
                    429 => 'Too many requests',
                    500 => 'Internal server error',
                    503 => 'Service unavailable',
                ];

                return ApiResponse::error(
                    $messages[$code] ?? 'HTTP error',
                    $code
                )->withHeaders($e->getHeaders());
            }

            return ApiResponse::error(
                'Internal server error',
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
