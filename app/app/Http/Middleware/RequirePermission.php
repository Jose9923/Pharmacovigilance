<?php

namespace App\Http\Middleware;

use App\Helpers\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Controla el acceso a una ruta mediante los permisos del usuario autenticado.
 */
class RequirePermission
{
    /**
     * Continúa si el usuario tiene al menos uno de los permisos indicados en la ruta.
     *
     * @param Request                   $request             Petición del usuario autenticado.
     * @param Closure(Request):Response $next                Siguiente paso en la cadena de middleware.
     * @param string                    ...$routePermissions Permisos alternativos que habilitan esta ruta.
     *
     * @return Response Respuesta de la ruta o estado 403 si falta un permiso habilitante.
     */
    public function handle(Request $request, Closure $next, string ...$routePermissions): Response
    {
        $userPermissions = $request->user()->permissions();

        foreach ($routePermissions as $permission) {
            if (in_array($permission, $userPermissions, true)) {
                return $next($request);
            }
        }

        return ApiResponse::error('You do not have permission to perform this action', 403);
    }
}
