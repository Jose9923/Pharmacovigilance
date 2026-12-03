<?php

namespace App\Http\Middleware;

use App\Helpers\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        if (! $request->user()->assignedRole->permissions()->where('permissions.name', $permission)->exists()) {
            return ApiResponse::error('You do not have permission to perform this action', 403);
        }

        return $next($request);
    }
}
