<?php

use App\Models\Company;
use App\Models\Pncp\PublicNotice;
use App\Models\PublicNoticeFavorite;
use App\Services\Addons\ModuleActivation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

/*
| Isolamento A × B do módulo "Licitações abertas" (ADR-0003, ADR-0023).
| O PNCP é dado público e global; o que é da empresa (ativação, favoritos, audiência) não pode vazar.
*/

beforeEach(function () {
    Artisan::call('migrate:fresh', [
        '--database' => 'pncp',
        '--path' => 'database/migrations/pncp',
        '--force' => true,
    ]);
});

function isoNotice(): PublicNotice
{
    return PublicNotice::query()->create([
        'uuid' => (string) Str::uuid(),
        'pncp_control_number' => (string) Str::uuid(),
        'org_cnpj' => '22222222000122',
        'org_name' => 'PREFEITURA ISOLAMENTO',
        'uf' => 'MG',
        'modality_code' => 6,
        'modality_name' => 'Pregão - Eletrônico',
        'year' => 2026,
        'sequence' => random_int(1, 999999),
        'object' => 'Aquisição de equipamento de informática isolado',
        'estimated_value' => 2000,
        'proposals_close_at' => CarbonImmutable::now()->addDays(5),
        'is_valid' => true,
        'pncp_url' => 'https://pncp.gov.br/app/editais/22222222000122/2026/2',
    ]);
}

it('answers 404 for every notice route of a company whose module is off, even when another company has it on', function () {
    $a = Company::factory()->create();
    $b = Company::factory()->create();
    app(ModuleActivation::class)->set($a, 'public_notices', true, platformAdmin());
    $notice = isoNotice();
    $adminB = companyAdminFor($b);

    $this->actingAs($adminB)->get(route('public-notices.index'))->assertNotFound();
    $this->actingAs($adminB)->get(route('public-notices.favorites'))->assertNotFound();
    $this->actingAs($adminB)->get(route('public-notices.show', $notice->uuid))->assertNotFound();
    $this->actingAs($adminB)->get(route('public-notices.items', $notice->uuid))->assertNotFound();
    $this->actingAs($adminB)->post(route('public-notices.favorite', $notice->uuid))->assertNotFound();

    expect(PublicNoticeFavorite::query()->withoutGlobalScope('company')->count())->toBe(0);
});

it('keeps the notice visible to company A and hides B favorites from the members of A', function () {
    $a = Company::factory()->create();
    $b = Company::factory()->create();
    $module = app(ModuleActivation::class);
    $module->set($a, 'public_notices', true, platformAdmin());
    $module->set($b, 'public_notices', true, platformAdmin());
    $notice = isoNotice();

    $this->actingAs(companyAdminFor($b))->post(route('public-notices.favorite', $notice->uuid));

    $this->actingAs(companyAdminFor($a))->get(route('public-notices.favorites'))
        ->assertOk()
        ->assertDontSee($notice->object);
    $this->actingAs(companyAdminFor($a))->get(route('public-notices.show', $notice->uuid))->assertOk();
    expect(PublicNoticeFavorite::query()->withoutGlobalScope('company')->where('company_id', $a->getKey())->count())->toBe(0);
});
