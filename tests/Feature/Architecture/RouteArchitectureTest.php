<?php

use App\Models\Concerns\BelongsToCompany;
use App\Models\Contracts\GuardsDeletion;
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

    expect($routes->count())->toBe(34);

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
        foreach (boundModels($route) as $class) {
            expect(is_subclass_of($class, GuardsDeletion::class))->toBeTrue($class);
        }
    }
});
