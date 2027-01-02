<?php

namespace App\Http\Middleware;

use App\Services\Legal\LegalAcceptanceService;
use App\Services\Support\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sem o aceite da versão atual dos termos, o usuário de empresa só chega às páginas dos termos,
 * à troca de senha, ao descadastro do resumo e à saída (ADR-0026).
 */
class EnsureLegalAccepted
{
    private const ALLOWED = ['legal.*', 'password.change', 'password.change.update', 'digest.unsubscribe', 'digest.unsubscribe.confirm', 'logout'];

    public function __construct(private readonly LegalAcceptanceService $acceptances) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Acesso de suporte (ADR-0016): o aceite é do dono da conta; o suporte nunca aceita por ele.
        if ($user === null
            || $request->routeIs(...self::ALLOWED)
            || Impersonation::state($request) !== null
            || ! $this->acceptances->isPending($user)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('legal.accept.pending')], 403);
        }

        return redirect()->guest(route('legal.accept'));
    }
}
