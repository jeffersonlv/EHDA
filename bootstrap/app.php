<?php

use App\Exceptions\CrossCompanyException;
use App\Exceptions\DeletionBlockedException;
use App\Exceptions\LastAdminException;
use App\Exceptions\ProtectedRoleException;
use App\Http\Middleware\BlockExportsDuringGrace;
use App\Http\Middleware\EnforceImpersonation;
use App\Http\Middleware\EnforceRememberLifetime;
use App\Http\Middleware\EnsureAddonActive;
use App\Http\Middleware\EnsureLegalAccepted;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureUserBelongsToCompany;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetActingCompany;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        // A04c: o MCP fica em /mcp, sem sessão nem CSRF (grupo "api", credencial no cabeçalho).
        api: __DIR__.'/../routes/api.php',
        apiPrefix: '',
        then: function (): void {
            // /up: sonda de saúde simples (texto puro). Não usa a página padrão do Laravel, que carrega CDN.
            Route::get('/up', fn () => response('OK', 200)->header('Content-Type', 'text/plain; charset=UTF-8'));

            // Um arquivo de rotas por módulo (M1+ acrescenta public-bodies, suppliers…),
            // para os módulos não editarem o mesmo arquivo. Todos usam o grupo "web".
            foreach (['admin', 'public-bodies', 'public-notices', 'kanban', 'products', 'suppliers', 'documents', 'tenders', 'quotes', 'calculator', 'post-sale', 'settings', 'support', 'support-tickets'] as $module) {
                $file = base_path("routes/{$module}.php");

                if (is_file($file)) {
                    Route::middleware('web')->group($file);
                }
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Headers de segurança em toda resposta (inclusive erros).
        $middleware->append(SecurityHeaders::class);

        // Quem foi desativado (ou teve a empresa suspensa) perde a sessão na próxima requisição.
        // "Manter conectado" vencido no servidor (SEC-02) também encerra a sessão.
        $middleware->web(append: [
            EnforceImpersonation::class,
            EnforceRememberLifetime::class,
            EnsureUserIsActive::class,
            EnsurePasswordChanged::class,
            EnsureLegalAccepted::class,
        ]);

        // O POST de cancelamento do resumo não tem sessão (o cliente de e-mail o envia sozinho): a credencial é a URL assinada.
        $middleware->validateCsrfTokens(except: ['digest/unsubscribe/*']);

        $middleware->alias([
            'addon' => EnsureAddonActive::class,
            'company' => EnsureUserBelongsToCompany::class,
            'acting-company' => SetActingCompany::class,
            'plan.exports' => BlockExportsDuringGrace::class,
        ]);

        // ADR-0016: a empresa da URL é definida antes de {role}/{user} serem resolvidos.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: SetActingCompany::class);
        // O acesso de suporte (validade e bloqueios) vale antes de qualquer outra regra de rota: 403, não 404.
        $middleware->prependToPriorityList(before: SetActingCompany::class, prepend: EnforceImpersonation::class);

        // Envio (não GET) de quem não está logado: quase sempre é sessão expirada. Avisa no login (UX 2.10).
        $middleware->redirectGuestsTo(function (Request $request) {
            if (! $request->isMethodSafe()) {
                $request->session()->flash('warning', __('app.ux.session_expired'));
            }

            return route('login');
        });
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()?->homeRoute() ?? route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // SEC-04: ação sobre usuário/perfil de outra empresa responde 404 (ADR-0003).
        $exceptions->map(CrossCompanyException::class, fn (CrossCompanyException $e) => new NotFoundHttpException(previous: $e));

        // Exclusão segura (M1, 2.9): volta à página com o motivo; 409 em JSON. Não é erro do sistema.
        $exceptions->dontReport(DeletionBlockedException::class);
        $exceptions->render(function (DeletionBlockedException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage(), 'reasons' => $e->reasons], 409);
            }

            return back()->with('error', $e->getMessage());
        });

        // Regras do ADR-0012 (último Admin, perfil protegido/em uso): erro amigável, nunca 500.
        $exceptions->dontReport([LastAdminException::class, ProtectedRoleException::class]);
        $exceptions->render(function (LastAdminException|ProtectedRoleException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->withInput($request->except(['password', 'current_password', 'password_confirmation']))->with('error', $e->getMessage());
        });

        // Sessão expirada num formulário (419): a página de erro leva a entrar de novo e lembra a página de origem
        // (mesmo host). O login já devolve à página pedida (QA-02). Em JSON, segue o padrão do framework.
        $renderSessionExpired = function (Request $request) {
            if ($request->expectsJson() || ! $request->hasSession()) {
                return null;
            }

            $parts = parse_url((string) $request->headers->get('referer', ''));

            if (is_array($parts) && ($parts['host'] ?? null) === $request->getHost()) {
                $path = '/'.ltrim((string) ($parts['path'] ?? '/'), '/');

                if (! str_starts_with($path, '//')) {
                    $request->session()->put('url.intended', $path.(isset($parts['query']) ? '?'.$parts['query'] : ''));
                }
            }

            return response()->view('errors.419', [], 419);
        };

        // O framework converte o 419 em HttpException antes de chamar os renderizadores: casa-se pelo status.
        $exceptions->render(fn (HttpException $e, Request $request) => $e->getStatusCode() === 419 ? $renderSessionExpired($request) : null);

        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->expectsJson());

        // Nunca registrar senhas/tokens no log de validação.
        $exceptions->dontFlash([
            'current_password',
            'password',
            'password_confirmation',
            'token',
        ]);
    })->create();
