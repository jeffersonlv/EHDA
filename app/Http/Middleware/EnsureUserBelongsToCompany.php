<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Área da empresa: exige usuário ligado a uma empresa. O admin da plataforma
 * (sem empresa) recebe 404.
 */
class EnsureUserBelongsToCompany
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->company_id === null || $user->company === null) {
            abort(404);
        }

        return $next($request);
    }
}
