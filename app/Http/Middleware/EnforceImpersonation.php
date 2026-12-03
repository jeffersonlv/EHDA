<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Services\Support\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Acesso de suporte (ADR-0016): vale 60 minutos, só enquanto o usuário acessado puder entrar, e bloqueia
 * (403) senha, redefinição de senha, usuários/perfis/ajustes, /admin e novos acessos. A identidade do
 * admin da plataforma vem da sessão do servidor, nunca do request.
 */
class EnforceImpersonation
{
    /** Nomes de rota bloqueados durante o acesso. */
    private const BLOCKED = [
        'password.*',
        'settings.index',
        'settings.users.*',
        'settings.roles.*',
        'admin.*',
        'support.impersonation.start',
    ];

    public function __construct(private readonly Impersonation $impersonation) {}

    public function handle(Request $request, Closure $next): Response
    {
        $state = Impersonation::state($request);

        if ($state === null) {
            return $next($request);
        }

        $user = $request->user();

        if ($user === null || (int) $user->getKey() !== (int) $state['user_id']) {
            // Sessão incoerente: não confia em nada e sai.
            $request->session()->forget(Impersonation::KEY);

            return $next($request);
        }

        if (Impersonation::expired($state)) {
            return $this->leave($request, $state, 'expired', 'support.flash.expired');
        }

        if (! $user->canSignIn()) {
            return $this->leave($request, $state, 'target_inactive', 'support.flash.target_inactive');
        }

        if ($request->routeIs(...self::BLOCKED)) {
            abort(403, __('support.blocked'));
        }

        return $next($request);
    }

    /**
     * @param  array{admin_id: int, user_id: int, company_id: int, started_at: int}  $state
     */
    private function leave(Request $request, array $state, string $reason, string $message): Response
    {
        $admin = $this->impersonation->end($request, $reason);
        $company = Company::query()->find($state['company_id']);

        if ($admin === null || $company === null) {
            return redirect()->route('login');
        }

        return redirect()->route('admin.companies.edit', $company)->with('error', __($message));
    }
}
