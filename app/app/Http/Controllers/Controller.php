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

abstract class Controller
{
    protected function crudError(Throwable $exception, string $notFoundMessage = 'Registro no encontrado'): JsonResponse
    {
        if ($exception instanceof AuthenticationException) {
            return ApiResponse::error('Credenciales no válidas', 401);
        }

        if ($exception instanceof AuthorizationException) {
            return ApiResponse::error($exception->getMessage(), 403);
        }

        if ($exception instanceof TokenInvalidException || $exception instanceof TokenExpiredException
            || $exception instanceof InvalidClaimException || $exception instanceof UserNotDefinedException) {
            return ApiResponse::error('El token no se puede renovar', 401)
                ->header('WWW-Authenticate', 'Bearer');
        }

        if ($exception instanceof ModelNotFoundException) {
            return ApiResponse::error($notFoundMessage, 404);
        }

        if ($exception instanceof ValidationException) {
            return ApiResponse::error('Error de validación', 422, $exception->errors());
        }

        if ($exception instanceof ConflictHttpException) {
            return ApiResponse::error($exception->getMessage(), 409);
        }

        if ($exception instanceof UniqueConstraintViolationException) {
            return ApiResponse::error('Ya existe un registro con esos datos', 409);
        }

        if ($exception instanceof QueryException && ($exception->errorInfo[0] ?? null) === '23000') {
            return ApiResponse::error('La operación entra en conflicto con datos relacionados', 409);
        }

        Log::error('Error al procesar la operación', [
            'action' => request()->route()?->getActionName(),
            'exception_type' => $exception::class,
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
        ]);

        return ApiResponse::error();
    }
}
