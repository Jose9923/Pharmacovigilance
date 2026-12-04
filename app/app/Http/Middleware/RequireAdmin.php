<?php

namespace App\Http\Middleware;

use App\Helpers\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restringe la administración de permisos al rol administrador.
 */
class RequireAdmin
{
    /**
     * Comprueba el rol del usuario autenticado antes de permitir la gestión de permisos.
     *
     * @param Request                   $request Petición del usuario autenticado.
     * @param Closure(Request):Response $next    Siguiente paso en la cadena de middleware.
     *
     * @return Response Respuesta de la ruta o estado 403 si el rol carece de acceso.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()->role !== 'administrador') {
            return ApiResponse::error('Only administrators can manage role permissions', 403);
        }

        return $next($request);
    }
}
