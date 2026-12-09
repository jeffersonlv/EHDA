<?php

namespace App\Http\Middleware;

use App\Services\Plans\PlanService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A04a (RA32, decisão do Jef): durante o prazo de 10 dias após vencimento ou atraso, nenhuma exportação CSV.
 * O resto do sistema segue funcionando. Ler e baixar arquivos não é exportação.
 */
class BlockExportsDuringGrace
{
    public function handle(Request $request, Closure $next): Response
    {
        $company = $request->user()?->company;

        if ($company !== null && app(PlanService::class)->exportsBlocked($company)) {
            return back()->withErrors(['export' => __('plans.exports_blocked')]);
        }

        return $next($request);
    }
}
