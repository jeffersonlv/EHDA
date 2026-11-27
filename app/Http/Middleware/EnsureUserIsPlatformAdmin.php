<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Área /admin: só o administrador da plataforma. Qualquer outro usuário recebe 404
 * (não revela que a área existe).
 */
class EnsureUserIsPlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isPlatformAdmin()) {
            abort(404);
        }

        return $next($request);
    }
}
