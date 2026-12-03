<?php

namespace App\Http\Middleware;

use App\Helpers\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePermission
{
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
