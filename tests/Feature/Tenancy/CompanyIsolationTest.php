<?php

use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Tests\Fixtures\Models\Probe;
use Tests\Fixtures\ProbeRoutes;

/*
| Isolamento A × B (ADR-0003) sobre o model de teste Probe (D11).
| Registros da empresa B são criados ANTES de actingAs().
*/

beforeEach(function () {
    ProbeRoutes::register();

    $this->companyA = Company::factory()->create(['name' => 'Alvorada Comércio e Serviços']);
    $this->companyB = Company::factory()->create(['name' => 'Boa Vista Suprimentos']);

    $this->userA = memberFor($this->companyA, 'manager');
    $this->userB = memberFor($this->companyB, 'manager');

    $make = function (string $name, Company $company): Probe {
        $probe = new Probe(['name' => $name]);
        $probe->company_id = $company->id;
        $probe->save();

        return $probe;
    };

    $this->probeA = $make('Probe A', $this->companyA);
    $this->probeB = $make('Probe B', $this->companyB);
});

it('lists only records of the authenticated company', function () {
    $this->actingAs($this->userA)->getJson('/_test/probes')
        ->assertOk()
        ->assertExactJson(['Probe A']);
});

it('returns 404 when accessing a record of another company', function (string $method) {
    $uri = '/_test/probes/'.$this->probeB->uuid;

    $this->actingAs($this->userA)->json($method, $uri, ['name' => 'Hackeado'])->assertNotFound();

    expect(Probe::withoutGlobalScopes()->find($this->probeB->id))
        ->not->toBeNull()
        ->name->toBe('Probe B');
})->with(['view' => 'GET', 'update' => 'PUT', 'delete' => 'DELETE']);

it('denies with 404 at the policy level even if the global scope is bypassed', function (string $ability) {
    $this->actingAs($this->userA);

    $probeB = Probe::withoutGlobalScopes()->findOrFail($this->probeB->id);
    $response = Gate::inspect($ability, $probeB);

    expect($response->denied())->toBeTrue()
        ->and($response->status())->toBe(404);
})->with(['view', 'update', 'delete']);

it('applies the company global scope to queries', function () {
    $this->actingAs($this->userA);

    expect(Probe::query()->count())->toBe(1)
        ->and(Probe::query()->find($this->probeB->id))->toBeNull()
        ->and(Probe::query()->where('uuid', $this->probeB->uuid)->first())->toBeNull()
        ->and(Probe::withoutGlobalScopes()->count())->toBe(2);
});

it('fills company_id from the authenticated user and ignores company_id from the request', function () {
    $response = $this->actingAs($this->userA)
        ->postJson('/_test/probes', ['name' => 'Novo', 'company_id' => $this->companyB->id])
        ->assertCreated();

    expect($response->json('company_id'))->toBe($this->companyA->id)
        ->and(Probe::withoutGlobalScopes()->where('company_id', $this->companyB->id)->count())->toBe(1);
});

it('refuses to save a record into another company while authenticated', function () {
    $this->actingAs($this->userA);

    $probe = new Probe(['name' => 'Intruso']);
    $probe->company_id = $this->companyB->id;

    expect(fn () => $probe->save())->toThrow(LogicException::class);
});

it('removes company_id from fillable even if a model declares it', function () {
    expect((new Probe)->getFillable())->toBe(['name']);

    $this->actingAs($this->userA);

    // company_id nunca é atribuído em massa: em ambiente não-produção o model é estrito e recusa.
    expect(fn () => Probe::query()->create(['name' => 'X', 'company_id' => $this->companyB->id]))
        ->toThrow(MassAssignmentException::class);
});

it('returns nothing to a platform admin through the company scope', function () {
    $this->actingAs(platformAdmin());

    expect(Probe::query()->count())->toBe(0)
        ->and(Probe::withoutGlobalScope('company')->count())->toBe(2);
});

it('denies everything without an authenticated user and filters explicitly with forCompany()', function () {
    // SEC-03: fail closed também sem login; jobs, comandos e URLs assinadas usam forCompany().
    expect(Auth::check())->toBeFalse()
        ->and(Probe::query()->count())->toBe(0)
        ->and(Probe::query()->forCompany($this->companyB)->pluck('name')->all())->toBe(['Probe B'])
        ->and(Probe::query()->forCompany($this->companyA->id)->pluck('name')->all())->toBe(['Probe A']);

    expect(Role::query()->forCompany($this->companyB)->pluck('company_id')->unique()->all())->toBe([$this->companyB->id]);
});

it('never widens access with forCompany() while authenticated (M-01)', function () {
    // Com usuário logado o escopo global continua valendo e forCompany() só soma o filtro:
    // pedir outra empresa devolve vazio (fail closed).
    $this->actingAs($this->userA);

    expect(Probe::query()->forCompany($this->companyB)->count())->toBe(0)
        ->and(Role::query()->forCompany($this->companyB)->count())->toBe(0)
        ->and(Probe::query()->forCompany($this->companyA)->pluck('name')->all())->toBe(['Probe A'])
        ->and(Role::query()->forCompany($this->companyA)->count())->toBe(3);

    $this->actingAs(platformAdmin());
    expect(Probe::query()->forCompany($this->companyB)->count())->toBe(0)
        ->and(Role::query()->forCompany($this->companyB)->count())->toBe(0);
});

it('uses random UUID v4 public keys in URLs', function () {
    expect($this->probeA->uuid)->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/')
        ->and($this->probeA->getRouteKeyName())->toBe('uuid')
        ->and($this->userA->uuid)->toMatch('/^[0-9a-f-]{36}$/')
        ->and($this->companyA->getRouteKeyName())->toBe('uuid');

    $this->actingAs($this->userA)->getJson('/_test/probes/'.$this->probeA->id)->assertNotFound();
    $this->actingAs($this->userA)->getJson('/_test/probes/'.$this->probeA->uuid)->assertOk();
});

it('shows only the own company name in the layout', function () {
    $this->actingAs($this->userA)->get('/dashboard')
        ->assertOk()
        ->assertSee('Alvorada Comércio e Serviços')
        ->assertDontSee('Boa Vista Suprimentos');
});

it('denies viewing another company through CompanyPolicy with 404', function () {
    $this->actingAs($this->userA);

    expect(Gate::inspect('view', $this->companyA)->allowed())->toBeTrue()
        ->and(Gate::inspect('view', $this->companyB)->status())->toBe(404);
});

it('answers 403, not 404, for a record of the own company without the module permission', function () {
    $operator = User::factory()->withRole(
        Role::factory()->create(['company_id' => $this->companyA->id])
    )->create();

    $this->actingAs($operator)->getJson('/_test/probes/'.$this->probeA->uuid)->assertForbidden();
    $this->actingAs($operator)->getJson('/_test/probes/'.$this->probeB->uuid)->assertNotFound();
});
