<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Support\ActingCompany;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Manutenção pela plataforma (ADR-0016): só o admin da plataforma (senão 404) e sempre na empresa
 * da URL ({company}, nunca do corpo). Roda antes da resolução dos bindings (ver bootstrap/app.php),
 * para que {role} e {user} sejam resolvidos dentro dessa empresa. O contexto é limpo ao fim da requisição.
 */
class SetActingCompany
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isPlatformAdmin() || ! $user->canSignIn()) {
            abort(404);
        }

        $param = $request->route('company');
        $company = $param instanceof Company ? $param : Company::query()->where('uuid', (string) $param)->firstOrFail();

        $previous = ActingCompany::current();
        ActingCompany::set($company);

        try {
            return $next($request);
        } finally {
            ActingCompany::set($previous);
        }
    }
}
