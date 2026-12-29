<?php

use App\Models\Company;
use Illuminate\Support\Facades\Artisan;

/*
| Painel de status da coleta do PNCP em /admin (ADR-0023): só o admin da plataforma, somente leitura.
*/

beforeEach(function () {
    Artisan::call('migrate:fresh', [
        '--database' => 'pncp',
        '--path' => 'database/migrations/pncp',
        '--force' => true,
    ]);
});

it('shows the collection status to the platform admin', function () {
    $this->actingAs(platformAdmin())
        ->get(route('admin.pncp.index'))
        ->assertOk()
        ->assertSee(__('public_notices.admin_status.title'))
        ->assertSee(__('public_notices.admin_status.space_label'));
});

it('hides the status page from a company admin with 404', function () {
    $company = Company::factory()->create();

    $this->actingAs(companyAdminFor($company))
        ->get(route('admin.pncp.index'))
        ->assertNotFound();
});

it('does not show a page to guests', function () {
    $this->get(route('admin.pncp.index'))->assertRedirect();
});

it('links to the PNCP status page from the admin menu, below plans and quotas', function () {
    $items = collect(config('ehda.admin_navigation'))->pluck('route')->values();

    expect($items->search('admin.pncp.index'))->toBe($items->search('admin.plans.index') + 1);

    $this->actingAs(platformAdmin())
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('href="'.route('admin.pncp.index').'"', false)
        ->assertSee(__('public_notices.admin_status.title'));
});
