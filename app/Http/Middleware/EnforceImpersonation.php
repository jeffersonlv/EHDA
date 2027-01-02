<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use App\Models\Company;
use App\Services\Support\Impersonation;
use App\Support\ActingCompany;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Acesso de suporte (ADR-0016): vale 60 minutos, só enquanto o usuário acessado puder entrar, e bloqueia
 * (403) senha, redefinição de senha, usuários/perfis/ajustes, /admin e novos acessos. A identidade do
 * admin da plataforma vem da sessão do servidor, nunca do request.
 */
class EnforceImpersonation
{
    /**
     * Negar por padrão (REV9-01): durante o acesso só os módulos de negócio, o fim do acesso e a saída.
     * Tudo o mais (settings.*, account.*, password.*, admin.*, support.* exceto o fim, rotas sem nome) é 403.
     * Rota nova precisa ser classificada aqui (teste de arquitetura percorre todas as rotas).
     */
    public const ALLOWED = [
        'home',
        'dashboard',
        // Painel personalizado: só leitura (ver e exportar). Alterar o layout fica bloqueado no acesso de suporte.
        'widgets.index',
        'widgets.export',
        // Busca global: só lê os módulos de negócio (cada um pela sua policy), por isso fica liberada no acesso de suporte.
        'search.index',
        // Central de avisos: lista de atenção dos módulos de negócio (leitura).
        'notifications.index',
        // (a marcação de leitura é escrita e continua negada no acesso de suporte)
        'tenders.*',
        // Licitações abertas (ADR-0023): consulta, detalhe e fragmento de itens permitidos no acesso de suporte; importação e pedido de itens (escrita) não estão aqui.
        'public-notices.index',
        'public-notices.favorites',
        'public-notices.show',
        'public-notices.items',
        'kanban.*',
        'quotes.*',
        'price-simulations.*',
        'suppliers.*',
        'public-bodies.*',
        'products.*',
        'segments.*',
        'documents.*',
        // Textos públicos; o aceite (legal.accept*) continua negado: é do dono da conta.
        'legal.terms',
        'legal.privacy',
        'support.impersonation.end',
        'logout',
    ];

    public function __construct(private readonly Impersonation $impersonation) {}

    public function handle(Request $request, Closure $next): Response
    {
        // REV9-06: o contexto de manutenção nunca atravessa requisições.
        ActingCompany::set(null);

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

        if ($request->route() !== null && ! $request->routeIs(...self::ALLOWED)) {
            abort(403, __('support.blocked'));
        }

        $response = $next($request);

        // REV9-05: baixar arquivo/exportar durante o acesso fica na trilha (leituras comuns não).
        if ($response->isSuccessful() && str_contains((string) $response->headers->get('Content-Disposition'), 'attachment')) {
            $subject = collect($request->route()->parameters())->first(fn ($value) => $value instanceof Model);
            AuditLog::record('support.download', $subject, ['route' => $request->route()->getName(), 'method' => $request->method()]);
        }

        return $response;
    }

    /**
     * @param  array{admin_id: int, user_id: int, company_id: int, started_at: int}  $state
     */
    private function leave(Request $request, array $state, string $reason, string $message): Response
    {
        $admin = $this->impersonation->end($request, $reason);
        $company = Company::query()->find($state['company_id']);

        // REV9-03: fetch/XHR recebe JSON 401 (o redirect seguiria para HTML da área da plataforma).
        if ($request->expectsJson()) {
            return response()->json(['message' => __($message), 'code' => 'support_'.$reason], 401);
        }

        if ($admin === null || $company === null) {
            return redirect()->route('login');
        }

        return redirect()->route('admin.companies.edit', $company)->with('error', __($message));
    }
}
