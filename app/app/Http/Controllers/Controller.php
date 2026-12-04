<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use PHPOpenSourceSaver\JWTAuth\Exceptions\InvalidClaimException;
use PHPOpenSourceSaver\JWTAuth\Exceptions\TokenExpiredException;
use PHPOpenSourceSaver\JWTAuth\Exceptions\TokenInvalidException;
use PHPOpenSourceSaver\JWTAuth\Exceptions\UserNotDefinedException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

/**
 * Traduce las excepciones de los controladores al formato de error de la API.
 */
abstract class Controller
{
    /**
     * Asigna el estado HTTP según la excepción y registra los fallos inesperados.
     *
     * @param Throwable $exception       Excepción capturada durante la operación.
     * @param string    $notFoundMessage Mensaje público cuando el recurso no existe.
     *
     * @return JsonResponse Error HTTP con los detalles de validación cuando corresponda.
     */
    protected function crudError(Throwable $exception, string $notFoundMessage = 'Record not found'): JsonResponse
    {
        if ($exception instanceof AuthenticationException) {
            return ApiResponse::error('Invalid credentials', 401);
        }

        if ($exception instanceof AuthorizationException) {
            return ApiResponse::error($exception->getMessage(), 403);
        }

        if (
            $exception instanceof TokenInvalidException || $exception instanceof TokenExpiredException
            || $exception instanceof InvalidClaimException || $exception instanceof UserNotDefinedException
        ) {
            return ApiResponse::error('The token could not be refreshed', 401)
                ->header('WWW-Authenticate', 'Bearer');
        }

        if ($exception instanceof ModelNotFoundException) {
            return ApiResponse::error($notFoundMessage, 404);
        }

        if ($exception instanceof ValidationException) {
            return ApiResponse::error('Validation failed', 422, $exception->errors());
        }

        if ($exception instanceof ConflictHttpException) {
            return ApiResponse::error($exception->getMessage(), 409);
        }

        if ($exception instanceof UniqueConstraintViolationException) {
            return ApiResponse::error('A record with these details already exists', 409);
        }

        if ($exception instanceof QueryException && ($exception->errorInfo[0] ?? null) === '23000') {
            return ApiResponse::error('This operation conflicts with a related record', 409);
        }

        Log::error('The operation could not be completed', [
            'action' => request()->route()?->getActionName(),
            'exception_type' => $exception::class,
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
        ]);

        return ApiResponse::error();
    }
}
