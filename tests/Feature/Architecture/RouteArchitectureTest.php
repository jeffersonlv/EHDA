<?php

use App\Models\Concerns\BelongsToCompany;
use App\Models\Contracts\GuardsDeletion;
use App\Models\PriceSimulation;
use App\Models\Quote;
use App\Models\Tender;
use App\Models\TenderItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Models\Probe;

/*
| Arquitetura das rotas (plano M1 5.2). Precisa da aplicação (rotas), por isso fica em Feature.
*/

/**
 * Classes de model ligadas por binding numa rota.
 *
 * @return list<class-string<Model>>
 */
function boundModels(RoutingRoute $route): array
{
    return collect($route->signatureParameters(['subClass' => Model::class]))
        ->map(fn (ReflectionParameter $p) => $p->getType()?->getName())
        ->filter()
        ->values()
        ->all();
}

/**
 * S-07/SEC-03: rotas sem "auth" que fazem binding de model de empresa e não exigem "signed".
 *
 * @return list<string>
 */
function unsignedCompanyRoutes(): array
{
    $offenders = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        $middleware = $route->gatherMiddleware();

        if (in_array('auth', $middleware, true) || in_array('signed', $middleware, true)) {
            continue;
        }

        foreach (boundModels($route) as $class) {
            if (in_array(BelongsToCompany::class, class_uses_recursive($class), true)) {
                $offenders[] = $route->uri();
            }
        }
    }

    return $offenders;
}

it('requires signed URLs on routes without login that bind a company model (S-07)', function () {
    expect(unsignedCompanyRoutes())->toBe([]);

    // Prova de que o teste detecta: rota aberta com binding de model de empresa.
    Route::middleware('web')->get('/_test/open/{probe}', fn (Probe $probe) => 'x');
    expect(unsignedCompanyRoutes())->toBe(['_test/open/{probe}']);

    // Com "signed" deixa de ser violação.
    Route::middleware(['web', 'signed'])->get('/_test/signed/{probe}', fn (Probe $probe) => 'x');
    expect(unsignedCompanyRoutes())->toBe(['_test/open/{probe}']);
});

it('protects every M1 route with auth, company and a can: middleware', function () {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => Str::startsWith((string) $r->getName(), ['public-bodies.', 'segments.', 'products.', 'suppliers.', 'documents.']));

    expect($routes->count())->toBe(42); // +4 restore (P2 desfazer); +4 catálogo do fornecedor

    foreach ($routes as $route) {
        $middleware = $route->gatherMiddleware();

        expect($middleware)->toContain('auth', 'company')
            ->and(collect($middleware)->contains(fn ($m) => is_string($m) && str_starts_with($m, 'can:')))->toBeTrue($route->getName());
    }
});

it('guards deletion on every model with a destroy route', function () {
    $destroy = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_ends_with((string) $r->getName(), '.destroy'));

    expect($destroy->count())->toBeGreaterThanOrEqual(5);

    foreach ($destroy as $route) {
        // A compra (M5b) e a NF (A03a) são alcançadas pelo empenho/item de empenho; a exclusão delas nunca é bloqueada (sem dependentes).
        // O perfil (M6b) é protegido no próprio model (Role::deleting: Admin do sistema e perfil com usuários).
        if (in_array($route->getName(), ['tenders.purchases.destroy', 'tenders.invoices.destroy', 'settings.roles.destroy', 'admin.companies.roles.destroy'], true)) {
            continue;
        }

        foreach (boundModels($route) as $class) {
            expect(is_subclass_of($class, GuardsDeletion::class))->toBeTrue($class);
        }
    }
});

it('protects every M2 route with auth, company and a can: middleware', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'tenders.'));

    // 15 do M2 + 9 do M5a (resultado, pós-venda e notas de empenho) + 5 da compra (M5b) + 2 do recebimento (M6a) + 5 da nota fiscal e 1 do CSV (A03a) + 6 dos anexos (A03b) + 1 do lembrete de agenda (ADR-0021).
    expect($routes->count())->toBe(44);

    foreach ($routes as $route) {
        $middleware = $route->gatherMiddleware();

        expect($middleware)->toContain('auth', 'company')
            ->and(collect($middleware)->contains(fn ($m) => is_string($m) && str_starts_with($m, 'can:')))->toBeTrue($route->getName());
    }

    // Filhas de {tender} com documento resolvem pelo edital (scopeBindings).
    foreach (['tenders.documents.detach', 'tenders.documents.destroy', 'tenders.documents.download'] as $name) {
        expect(Route::getRoutes()->getByName($name)->enforcesScopedBindings())->toBeTrue($name);
    }
});

it('keeps server-only tender columns out of mass assignment', function () {
    expect((new Tender)->getFillable())->not->toContain('status', 'status_pending', 'created_by', 'company_id', 'public_body_id', 'session_at')
        ->and((new TenderItem)->getFillable())->not->toContain('result', 'position', 'awarded_unit_price', 'awarded_total', 'result_informed_at', 'result_informed_by', 'tender_id', 'product_id', 'company_id');
});

it('protects every M3 route with auth, company and a can: middleware', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'quotes.'));

    expect($routes->count())->toBe(11); // +1 restore (P2 desfazer)

    foreach ($routes as $route) {
        $middleware = $route->gatherMiddleware();

        expect($middleware)->toContain('auth', 'company')
            ->and(collect($middleware)->contains(fn ($m) => is_string($m) && str_starts_with($m, 'can:')))->toBeTrue($route->getName());
    }
});

it('keeps the quote model scoped, guarded and with server-only columns out of mass assignment', function () {
    expect(class_uses_recursive(Quote::class))->toContain(BelongsToCompany::class)
        ->and(is_subclass_of(Quote::class, GuardsDeletion::class))->toBeTrue()
        ->and((new Quote)->getFillable())->not->toContain('status', 'number', 'company_id', 'product_id', 'supplier_id', 'contact_id', 'tender_item_id', 'datasheet_path', 'requested_by', 'answered_by', 'response_days');
});

it('keeps quote controllers away from Storage/DB and never serves the PDF inline', function () {
    foreach (glob(app_path('Http/Controllers/Quote*.php')) as $file) {
        $code = file_get_contents($file);

        expect($code)->not->toMatch('/(?<![A-Za-z])Storage::/')->and($code)->not->toContain('DB::')->and($code)->not->toMatch('/->inline\(|response\(\)->file\(/');
    }
});

it('protects every M4 route with auth, company and a can: middleware, and throttles the export', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'price-simulations.'));

    expect($routes->count())->toBe(8);

    foreach ($routes as $route) {
        $middleware = $route->gatherMiddleware();

        expect($middleware)->toContain('auth', 'company')
            ->and(collect($middleware)->contains(fn ($m) => is_string($m) && str_starts_with($m, 'can:')))->toBeTrue($route->getName());
    }

    expect(Route::getRoutes()->getByName('price-simulations.export')->gatherMiddleware())->toContain('throttle:exports');
});

it('keeps server-only simulation columns out of mass assignment', function () {
    expect((new PriceSimulation)->getFillable())
        ->not->toContain('company_id', 'product_id', 'quote_id', 'tender_item_id', 'final_price', 'net_margin', 'worth_it', 'calculation_version', 'created_by', 'updated_by');
});

// Nota do M5b (3.4): visões de auditoria precisam do filtro de "Margens"; sem a classe, nenhuma rota de auditoria pode existir.
it('has no audit route without the AuditViewFilter class', function () {
    $pattern = '/(^|[.\/-])(audit|auditoria|activity|history|historico)/i';
    // ADR-0030: o histórico do Kanban só guarda nomes de quadro, coluna e cartão; não lê audit_logs nem valores.
    $withoutValues = ['kanban.activity'];
    $auditRoutes = collect(Route::getRoutes()->getRoutes())
        ->reject(fn ($route) => in_array($route->getName(), $withoutValues, true))
        // REV7-02: nome e URI testados separadamente (rota sem nome também conta) e mais palavras de trilha/histórico.
        ->filter(fn ($route) => preg_match($pattern, (string) $route->getName()) === 1 || preg_match($pattern, $route->uri()) === 1)
        ->map(fn ($route) => $route->uri())
        ->all();

    expect($auditRoutes === [] || class_exists('App\Services\Audit\AuditViewFilter'))->toBeTrue(
        'Rota de auditoria sem App\Services\Audit\AuditViewFilter (ocultar custo, frete, tributo e margem sem "Ver" em Margens): '.implode(', ', $auditRoutes),
    );
});

it('matches unnamed audit-like routes by URI (REV7-02)', function () {
    $pattern = '/(^|[.\/-])(audit|auditoria|activity|history|historico)/i';

    foreach (['audit-logs', 'settings/auditoria', 'admin/activity', 'x.history'] as $uri) {
        expect(preg_match($pattern, $uri))->toBe(1, $uri);
    }
    expect(preg_match($pattern, 'tenders/{tender}/results'))->toBe(0);
});

// M6b: toda rota de Configurações e da plataforma tem auth, escopo (company ou platform-admin) e autorização no servidor.
it('protects every M6b route with auth, scope and an authorization middleware', function () {
    $settings = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'settings.'));
    $admin = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'admin.'));

    // 26 de Configurações (perfis 6, usuários 10, empresa 4 com o cancelamento do plano e o desfazer, índice 1, Conectar minha IA 4: A04c, armazenamento 2: aba Armazenamento e pedido de cota, logs 1: aba Logs) e 35 da plataforma (9 do M6b, inclusive o plano da empresa do A04a, + 16 da manutenção da empresa, ADR-0016: perfis 6, usuários 10, + 8 do financeiro A06, + 1 da aba Plano, + 1 do encerramento do plano pela plataforma). ADR-0029: +1 em cada, retirar o login em duas etapas.
    expect($settings->count())->toBe(29)->and($admin->count())->toBe(44); // +4 dos chamados de suporte (ADR-0028)

    foreach ($settings as $route) {
        expect($route->gatherMiddleware())->toContain('auth', 'company')
            ->and(collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'can:')))->toBeTrue($route->getName());
    }

    foreach ($admin as $route) {
        expect($route->gatherMiddleware())->toContain('auth', 'platform-admin')
            ->and(collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'can:')))->toBeTrue($route->getName());
    }

    foreach (['password.change', 'password.change.update'] as $name) {
        expect(Route::getRoutes()->getByName($name)->gatherMiddleware())->toContain('auth');
    }
    expect(Route::getRoutes()->getByName('password.change.update')->gatherMiddleware())->toContain('throttle:password-change')
        ->and(Route::getRoutes()->getByName('settings.users.reset-password')->gatherMiddleware())->toContain('throttle:password-reset-admin');
});
