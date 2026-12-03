<?php

namespace App\Http\Middleware;

use App\Helpers\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()->role !== 'administrador') {
            return ApiResponse::error('Only administrators can manage role permissions', 403);
        }

        return $next($request);
    }
}
