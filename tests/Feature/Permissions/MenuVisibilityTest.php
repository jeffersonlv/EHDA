<?php

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\PermissionEffect;
use App\Models\Company;
use App\Models\User;
use App\Services\Permissions\PermissionManager;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->company = Company::factory()->create();

    // Simula módulos que ainda não existem no M0 (cada módulo "acende" o seu item ao registrar a rota).
    Route::middleware(['web', 'auth', 'company', 'can:tenders.view'])->get('/_test/editais', fn () => 'editais')->name('tenders.index');
    Route::middleware(['web', 'auth', 'company', 'can:financials.view'])->get('/_test/margens', fn () => 'margens')->name('financials.index');
    Route::middleware(['web', 'auth', 'company', 'can:manage-company'])->get('/_test/configuracoes', fn () => 'cfg')->name('settings.index');
    Route::getRoutes()->refreshNameLookups();
});

it('hides a module from the menu without View and the route answers 403', function () {
    $user = memberFor($this->company, 'manager');
    app(PermissionManager::class)->setOverride($user, Module::Tenders, PermissionAction::View, PermissionEffect::Deny);

    $this->actingAs($user)->get('/dashboard')->assertOk()->assertDontSee('Editais');
    $this->actingAs($user)->get('/_test/editais')->assertForbidden();
});

it('shows a module in the menu with View', function () {
    $this->actingAs(memberFor($this->company, 'operator'))->get('/dashboard')
        ->assertSee('Editais')
        ->assertSee(route('tenders.index'), false);
});

it('shows a module granted only by an individual allow', function () {
    $role = app(PermissionManager::class)->createRole($this->company, 'Leitor');
    $user = User::factory()->withRole($role)->create();

    $this->actingAs($user)->get('/dashboard')->assertDontSee('Editais');

    app(PermissionManager::class)->setOverride($user, Module::Tenders, PermissionAction::Create, PermissionEffect::Allow);

    $this->actingAs($user)->get('/dashboard')->assertSee('Editais');
    $this->actingAs($user)->get('/_test/editais')->assertOk();
});

it('shows Configurações only to the company Admin', function () {
    $this->actingAs(memberFor($this->company, 'manager'))->get('/dashboard')->assertDontSee('Configurações');
    $this->actingAs(memberFor($this->company, 'manager'))->get('/_test/configuracoes')->assertForbidden();

    $this->actingAs(companyAdminFor($this->company))->get('/dashboard')->assertSee('Configurações');
    $this->actingAs(companyAdminFor($this->company))->get('/_test/configuracoes')->assertOk();
});

it('blocks the financial module for the Operador', function () {
    $this->actingAs(memberFor($this->company, 'operator'))->get('/_test/margens')->assertForbidden();
    $this->actingAs(memberFor($this->company, 'manager'))->get('/_test/margens')->assertOk();
});
