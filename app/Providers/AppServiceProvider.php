<?php

namespace App\Providers;

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Http\Middleware\EnsureUserIsPlatformAdmin;
use App\Models\User;
use App\Services\Addons\ModuleActivation;
use App\Services\Permissions\PermissionResolver;
use App\Support\AccessLogLine;
use App\Support\NavigationBadges;
use App\Support\ProductionHardening;
use App\Support\SettingsRoutes;
use Carbon\Carbon;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Permissão efetiva com cache por requisição/job (ADR-0012).
        $this->app->scoped(PermissionResolver::class);
        $this->app->scoped(ModuleActivation::class);
        // Contadores do menu: um cálculo por requisição (o painel os alimenta, M6a).
        $this->app->scoped(NavigationBadges::class);
    }

    public function boot(): void
    {
        // Telas de usuários/perfis/ajustes: sem contexto explícito valem as Configurações da empresa (ADR-0016).
        View::composer('settings.*', function ($view) {
            if (! array_key_exists('routes', $view->getData())) {
                $view->with('routes', new SettingsRoutes);
            }
        });

        // Produção: URLs sempre de APP_URL (sem Host do request), cookie secure, debug desligado.
        ProductionHardening::apply($this->app->environment(['production', 'staging'])); // homologação pública = mesmas proteções

        // Fora de produção, erros de modelagem aparecem cedo (lazy loading, atributo inexistente,
        // atributo descartado na atribuição em massa).
        Model::shouldBeStrict(! $this->app->isProduction());

        Carbon::setLocale('pt_BR');

        // A09: bloqueio por excesso de tentativas de login vai para o log de segurança
        // (e-mail só como hash; nunca a senha).
        Event::listen(Lockout::class, function (Lockout $event) {
            Log::channel('security')->warning('Login bloqueado por excesso de tentativas', [
                'ip' => $event->request->ip(),
                'email_hash' => hash('sha256', mb_strtolower(trim((string) $event->request->input('email')))),
            ]);
        });

        // Log de acesso (canal "access"): uma linha por requisição, depois da resposta. Falha de log nunca quebra a requisição.
        Event::listen(RequestHandled::class, function (RequestHandled $event) {
            try {
                $request = $event->request;
                $response = $event->response;

                if ($request->getPathInfo() === '/up') {
                    return; // sonda de saúde: sem ruído no log
                }

                $streamed = $response instanceof StreamedResponse || $response instanceof BinaryFileResponse;

                Log::channel('access')->info(AccessLogLine::format(
                    ip: (string) $request->ip(),
                    at: now(),
                    method: $request->getMethod(),
                    path: $request->getPathInfo(),
                    protocol: (string) $request->server->get('SERVER_PROTOCOL', 'HTTP/1.1'),
                    status: $response->getStatusCode(),
                    bytes: $streamed ? null : strlen((string) $response->getContent()),
                    referer: (string) $request->headers->get('referer', ''),
                    userAgent: (string) $request->headers->get('user-agent', ''),
                ));
            } catch (Throwable) {
                // o log de acesso é auxiliar: nunca interrompe a resposta
            }
        });

        // Alias registrado aqui (e não em bootstrap/app.php) para o módulo admin ficar isolado.
        Route::aliasMiddleware('platform-admin', EnsureUserIsPlatformAdmin::class);

        // Senha forte (OWASP A07). Sem uncompromised(): consultaria API externa.
        Password::defaults(function () {
            return Password::min(10)->letters()->mixedCase()->numbers()->symbols();
        });

        // Login: limite grosso por IP; o limite fino por e-mail+IP fica no LoginRequest.
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(20)->by('login|'.$request->ip());
        });

        RateLimiter::for('password-reset', function (Request $request) {
            return Limit::perMinute(5)->by('password-reset|'.$request->ip());
        });

        // M6b: troca de senha e redefinição pelo Admin, por usuário (não por IP: o ataque seria com a sessão roubada).
        RateLimiter::for('password-change', fn (Request $request) => Limit::perMinute(5)->by('password-change|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(10)->by('two-factor|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('public-notices', fn (Request $request) => Limit::perMinute(60)->by('public-notices|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('digest-unsubscribe', fn (Request $request) => Limit::perMinute(20)->by('digest-unsubscribe|'.$request->ip()));
        RateLimiter::for('storage-quota', fn (Request $request) => Limit::perMinute(5)->by('storage-quota|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('password-reset-admin', fn (Request $request) => Limit::perMinute(10)->by('password-reset-admin|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // M1: contadores separados por tipo de operação (QA1-02, SEC1-02), por usuário.
        // Limiter nomeado = chave própria (md5 do nome + usuário): download não consome a cota do export.
        foreach (['exports' => 'exports_per_minute', 'downloads' => 'downloads_per_minute', 'document-uploads' => 'uploads_per_minute'] as $name => $key) {
            RateLimiter::for($name, function (Request $request) use ($key) {
                return Limit::perMinute((int) config("ehda.rate_limits.{$key}"))->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()));
            });
        }

        $this->registerPermissions();
    }

    /**
     * Motor de permissões (ADR-0012):
     * - Gate "{módulo}.{ação}" (ex.: tenders.view) para rotas (middleware can:) e policies.
     * - Gate "manage-company" para Configurações (perfis, usuários, permissões): só o Admin do sistema.
     * - @canModule('tenders') / @canModule('tenders', 'create') para o menu e botões.
     *   Esconder botão não é controle de acesso: a rota sempre tem policy ou can:.
     */
    private function registerPermissions(): void
    {
        foreach (Module::cases() as $module) {
            foreach ($module->actions() as $action) {
                Gate::define(
                    "{$module->value}.{$action->value}",
                    fn (User $user) => app(PermissionResolver::class)->allows($user, $module, $action),
                );
            }
        }

        Gate::define('manage-company', fn (User $user) => $user->canManageCompany());

        Blade::if('canModule', function (Module|string $module, PermissionAction|string $action = 'view') {
            return app(PermissionResolver::class)->allows(auth()->user(), $module, $action);
        });
    }
}
