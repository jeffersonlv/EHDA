<?php

use App\Models\Company;
use App\Models\Pncp\PublicNotice;
use App\Services\Addons\ModuleActivation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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

it('lists the item delay reports on the admin page, with no company data', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = PublicNotice::query()->create([
        'uuid' => (string) Str::uuid(),
        'pncp_control_number' => (string) Str::uuid(),
        'org_cnpj' => '11111111000111',
        'org_name' => 'PREFEITURA RELATO',
        'uf' => 'SP',
        'modality_code' => 4,
        'modality_name' => 'Concorrência - Eletrônica',
        'year' => 2026,
        'sequence' => 77,
        'object' => 'Aquisição de papel para relatório de demora',
        'proposals_close_at' => CarbonImmutable::now()->addDays(5),
        'is_valid' => true,
        'pncp_url' => 'https://pncp.gov.br/app/editais/11111111000111/2026/77',
        'items_for_update_at' => now()->subMinutes(2),
    ]);

    $this->actingAs(companyAdminFor($company))
        ->postJson(route('public-notices.items.delay', $notice->uuid), ['elapsed_seconds' => 47])
        ->assertNoContent();

    expect(DB::connection('pncp')->table('public_notice_item_delay_reports')->count())->toBe(1);

    $this->actingAs(platformAdmin())
        ->get(route('admin.pncp.index'))
        ->assertOk()
        ->assertSee('Aquisição de papel para relatório de demora', false)
        ->assertSee('00:47', false);
});

it('does not store a delay report without a valid elapsed time', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = PublicNotice::query()->create([
        'uuid' => (string) Str::uuid(),
        'pncp_control_number' => (string) Str::uuid(),
        'org_cnpj' => '11111111000111',
        'org_name' => 'PREFEITURA RELATO',
        'uf' => 'SP',
        'modality_code' => 4,
        'modality_name' => 'Concorrência - Eletrônica',
        'year' => 2026,
        'sequence' => 78,
        'object' => 'Outro edital',
        'proposals_close_at' => CarbonImmutable::now()->addDays(5),
        'is_valid' => true,
        'pncp_url' => 'https://pncp.gov.br/app/editais/11111111000111/2026/78',
    ]);

    $this->actingAs(companyAdminFor($company))
        ->postJson(route('public-notices.items.delay', $notice->uuid), ['elapsed_seconds' => -5])
        ->assertUnprocessable();

    expect(DB::connection('pncp')->table('public_notice_item_delay_reports')->count())->toBe(0);
});
