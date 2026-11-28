<?php

use App\Enums\Module;
use App\Enums\PermissionAction as A;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Services\Permissions\PermissionResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Fixtures\Models\Probe;
use Tests\Fixtures\ProbeRoutes;

/*
| QA (M0): lacunas de isolamento A × B e ordem 404 → 403 nas rotas existentes
| e nas rotas-modelo do Probe/Role.
*/

beforeEach(function () {
    ProbeRoutes::register();

    Route::middleware(['web', 'auth', 'company'])->delete('/_test/roles/{role}', function (Role $role) {
        Gate::authorize('delete', $role);

        return 'ok';
    });

    $this->companyA = Company::factory()->create(['name' => 'Alvorada Comércio e Serviços']);
    $this->companyB = Company::factory()->create(['name' => 'Boa Vista Suprimentos']);

    $make = function (string $name, Company $company): Probe {
        $probe = new Probe(['name' => $name]);
        $probe->company_id = $company->id;
        $probe->save();

        return $probe;
    };

    $this->probeA = $make('Probe A', $this->companyA);
    $this->probeB = $make('Probe B', $this->companyB);

    // Perfil sem nenhuma permissão na empresa A.
    $this->noPermsA = User::factory()->withRole(Role::factory()->create(['company_id' => $this->companyA->id]))->create();
});

it('answers 404 (not 403) for another company record even without permission, for every verb', function (string $method) {
    $this->actingAs($this->noPermsA)->json($method, '/_test/probes/'.$this->probeB->uuid, ['name' => 'X'])->assertNotFound();
    $this->actingAs($this->noPermsA)->json($method, '/_test/probes/'.$this->probeA->uuid, ['name' => 'X'])->assertForbidden();

    expect(Probe::withoutGlobalScopes()->whereKey([$this->probeA->id, $this->probeB->id])->pluck('name')->sort()->values()->all())
        ->toBe(['Probe A', 'Probe B']);
})->with(['view' => 'GET', 'update' => 'PUT', 'delete' => 'DELETE']);

it('answers 403 on list and create without the module permission', function () {
    $this->actingAs($this->noPermsA)->getJson('/_test/probes')->assertForbidden();
    $this->actingAs($this->noPermsA)->postJson('/_test/probes', ['name' => 'Novo'])->assertForbidden();

    expect(Probe::withoutGlobalScopes()->count())->toBe(2);
});

it('returns 404 on every company resource route for the platform admin', function (string $method, string $which) {
    $uri = $which === 'list' ? '/_test/probes' : '/_test/probes/'.$this->probeA->uuid;

    $this->actingAs(platformAdmin())->json($method, $uri, ['name' => 'X'])->assertNotFound();
})->with([
    'list' => ['GET', 'list'],
    'create' => ['POST', 'list'],
    'view' => ['GET', 'item'],
    'update' => ['PUT', 'item'],
    'delete' => ['DELETE', 'item'],
]);

it('logs out a user of a suspended company on company resource routes', function () {
    $user = memberFor($this->companyA, 'manager');
    $this->companyA->forceFill(['status' => 'suspended'])->save();

    $this->actingAs($user)->getJson('/_test/probes/'.$this->probeA->uuid)->assertRedirect(route('login'));
    $this->assertGuest();
});

it('returns 404 when deleting a role of another company', function () {
    $adminA = companyAdminFor($this->companyA);
    $roleB = roleOf($this->companyB, 'operator');

    $this->actingAs($adminA)->deleteJson('/_test/roles/'.$roleB->uuid)->assertNotFound();
    $this->actingAs(memberFor($this->companyA, 'manager'))->deleteJson('/_test/roles/'.$roleB->uuid)->assertNotFound();
    $this->actingAs(memberFor($this->companyA, 'manager'))->deleteJson('/_test/roles/'.roleOf($this->companyA, 'operator')->uuid)->assertForbidden();
});

it('never shows data of company B on any GET route of the app for a user of company A', function () {
    $this->companyB->forceFill(['legal_name' => 'Boa Vista Suprimentos Ltda'])->save();
    $userA = companyAdminFor($this->companyA);

    $uris = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => in_array('GET', $route->methods(), true))
        ->map(fn ($route) => $route->uri())
        ->reject(fn (string $uri) => str_starts_with($uri, '_test') || str_contains($uri, '{') || str_starts_with($uri, 'storage'))
        ->values();

    expect($uris)->toContain('dashboard', 'admin', 'login', '/');

    foreach ($uris as $uri) {
        $response = $this->actingAs($userA)->followingRedirects()->get('/'.ltrim($uri, '/'));
        // M1: exports CSV são respostas em stream.
        $content = $response->baseResponse instanceof StreamedResponse ? $response->streamedContent() : $response->getContent();

        expect($content)->not->toContain('Boa Vista Suprimentos')
            ->and($content)->not->toContain($this->companyB->cnpj)
            ->and($content)->not->toContain($this->companyB->uuid);
    }
});

it('returns 404 on /admin for the company Admin as well (not only members)', function () {
    $this->actingAs(companyAdminFor($this->companyA))->get('/admin')->assertNotFound();
    $this->actingAs(companyAdminFor($this->companyA))->get('/admin?page=2')->assertNotFound();
});

it('grants nothing when role_id points to a role of another company (bypassing the model)', function () {
    $user = memberFor($this->companyA, 'manager');
    DB::table('users')->where('id', $user->id)->update(['role_id' => roleOf($this->companyB, 'admin')->id]);

    $fresh = User::query()->findOrFail($user->id);

    expect(app(PermissionResolver::class)->allows($fresh, Module::Tenders, A::View))->toBeFalse()
        ->and($fresh->isCompanyAdmin())->toBeFalse()
        ->and(Gate::forUser($fresh)->allows('manage-company'))->toBeFalse();
});
