<?php

use App\Models\Company;
use App\Models\Pncp\PublicNotice;
use App\Services\Addons\ModuleActivation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

/*
| Sistema de origem em destaque na busca e no detalhe (pedido do Jef, 2026-12-30).
*/

function sourceNotice(array $attributes = []): PublicNotice
{
    return PublicNotice::query()->create(array_merge([
        'uuid' => (string) Str::uuid(),
        'pncp_control_number' => (string) Str::uuid(),
        'org_cnpj' => '11111111000111',
        'org_name' => 'PREFEITURA EXEMPLO',
        'uf' => 'SP',
        'municipality' => 'Exemplópolis',
        'modality_code' => 6,
        'modality_name' => 'Pregão - Eletrônico',
        'year' => 2026,
        'sequence' => random_int(1, 999999),
        'object' => 'Aquisição de material de escritório',
        'estimated_value' => 1000,
        'proposals_close_at' => CarbonImmutable::now()->addDays(5),
        'is_valid' => true,
        'pncp_url' => 'https://pncp.gov.br/app/editais/11111111000111/2026/1',
        'items_collected_at' => now(),
        'files_collected_at' => now(),
    ], $attributes));
}

beforeEach(function () {
    Carbon\Carbon::setTestNow('2026-12-28 12:00:00');
    Artisan::call('migrate:fresh', [
        '--database' => 'pncp',
        '--path' => 'database/migrations/pncp',
        '--force' => true,
    ]);
});

afterEach(fn () => Carbon\Carbon::setTestNow());

it('shows the source system as a badge on each card of the search', function () {
    $a = Company::factory()->create();
    app(ModuleActivation::class)->set($a, 'public_notices', true, platformAdmin());
    sourceNotice(['object' => 'Compra com origem', 'source_system' => 'Portal de Compras Públicas', 'source_url' => 'https://compraspublicas.exemplo.gov.br/1']);

    $this->actingAs(companyAdminFor($a))->get(route('public-notices.index'))
        ->assertOk()
        ->assertSee('badge-brand')
        ->assertSee('Sistema de origem: Portal de Compras Públicas');
});

it('shows no source line on the search card when the source system is unknown', function () {
    $a = Company::factory()->create();
    app(ModuleActivation::class)->set($a, 'public_notices', true, platformAdmin());
    sourceNotice(['object' => 'Compra sem origem', 'source_system' => null, 'source_url' => null]);

    $this->actingAs(companyAdminFor($a))->get(route('public-notices.index'))
        ->assertOk()
        ->assertSee('Compra sem origem')
        ->assertDontSee('Sistema de origem não informado');
});

it('highlights the source system and its link on the detail page', function () {
    $a = Company::factory()->create();
    app(ModuleActivation::class)->set($a, 'public_notices', true, platformAdmin());
    $notice = sourceNotice(['source_system' => 'Portal de Compras Públicas', 'source_url' => 'https://compraspublicas.exemplo.gov.br/1']);

    $this->actingAs(companyAdminFor($a))->get(route('public-notices.show', $notice->uuid))
        ->assertOk()
        ->assertSee('Onde o pregão acontece')
        ->assertSee('Portal de Compras Públicas')
        ->assertSee('href="https://compraspublicas.exemplo.gov.br/1"', false)
        ->assertSee('Ver no sistema de origem');
});

it('explains on the detail page when the source system is unknown and hides the button', function () {
    $a = Company::factory()->create();
    app(ModuleActivation::class)->set($a, 'public_notices', true, platformAdmin());
    $notice = sourceNotice(['source_system' => null, 'source_url' => null]);

    $this->actingAs(companyAdminFor($a))->get(route('public-notices.show', $notice->uuid))
        ->assertOk()
        ->assertSee('O sistema de origem não foi informado pelo PNCP')
        ->assertDontSee('Ver no sistema de origem');
});

it('keeps the source system of company A away from company C (404)', function () {
    $a = Company::factory()->create();
    $c = Company::factory()->create();
    app(ModuleActivation::class)->set($a, 'public_notices', true, platformAdmin());
    $adminA = companyAdminFor($a);
    $adminC = companyAdminFor($c);
    $notice = sourceNotice(['source_system' => 'Sistema Secreto Alfa']);

    $this->actingAs($adminA)->get(route('public-notices.show', $notice->uuid))
        ->assertOk()
        ->assertSee('Sistema Secreto Alfa');

    // Sem módulo ativo, a empresa C não abre o detalhe (404), mesmo sabendo o UUID.
    $this->actingAs($adminC)->get(route('public-notices.show', $notice->uuid))->assertNotFound();
});
