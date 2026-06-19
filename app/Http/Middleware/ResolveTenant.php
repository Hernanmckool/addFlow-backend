<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        // Tenant is resolved from the authenticated user
        // This middleware runs after Sanctum auth for protected routes
        // For public routes (login, csrf), it's a no-op
        if ($request->user() && $request->user()->tenant_id) {
            app()->instance('current_tenant_id', $request->user()->tenant_id);
        }

        return $next($request);
    }
}
