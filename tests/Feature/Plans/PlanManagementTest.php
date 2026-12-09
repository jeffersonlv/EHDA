<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Subscription;
use App\Services\Plans\PlanManager;
use App\Services\Plans\PlanService;

/*
| A04a: plano na criação (RA35), subir o plano (RA36), descer recusado (RA36/RA39), Stripe prevalece (RA38), auditoria (RA6).
*/

function manualPlanOf(Company $company): ?string
{
    return Subscription::ofCompany($company)->where('source', 'manual')->whereIn('status', ['active', 'trialing'])->value('plan');
}

it('lets the platform raise a manual plan and audits the change', function () {
    $company = Company::factory()->create();
    app(PlanManager::class)->createManual($company, 'silver');
    $platform = platformAdmin();

    $this->actingAs($platform)->post(route('admin.companies.plan', $company), ['plan' => 'gold'])->assertSessionHasNoErrors();

    expect(app(PlanService::class)->resolve($company)['plan'])->toBe('gold')
        ->and(Subscription::ofCompany($company)->where('status', 'active')->count())->toBe(1)
        ->and(AuditLog::where('action', 'platform.plan_changed')->where('subject_id', $company->getKey())->exists())->toBeTrue();
});

it('refuses to lower a plan, to repeat it, and to change a legacy company down', function () {
    $company = Company::factory()->create();
    app(PlanManager::class)->createManual($company, 'gold');
    $platform = platformAdmin();

    $this->actingAs($platform)->post(route('admin.companies.plan', $company), ['plan' => 'silver'])->assertSessionHasErrors('plan');
    $this->actingAs($platform)->post(route('admin.companies.plan', $company), ['plan' => 'gold'])->assertSessionHasErrors('plan');

    $legacy = Company::factory()->create();
    $this->actingAs($platform)->post(route('admin.companies.plan', $legacy), ['plan' => 'diamond'])->assertSessionHasErrors('plan');
    $this->actingAs($platform)->post(route('admin.companies.plan', $legacy), ['plan' => 'bogus'])->assertSessionHasErrors('plan');

    expect(app(PlanService::class)->resolve($company)['plan'])->toBe('gold')
        ->and(app(PlanService::class)->resolve($legacy)['plan'])->toBe('diamond');
});

it('refuses manual changes for a company that pays through Stripe', function () {
    $company = Company::factory()->create();
    $subscription = new Subscription(['plan' => 'silver', 'status' => 'active', 'source' => 'stripe']);
    $subscription->company_id = $company->getKey();
    $subscription->save();

    $this->actingAs(platformAdmin())->post(route('admin.companies.plan', $company), ['plan' => 'ia'])->assertSessionHasErrors('plan');

    expect(app(PlanService::class)->resolve($company)['plan'])->toBe('silver');
});

it('requires a plan when the platform creates a company', function () {
    $this->actingAs(platformAdmin())->post(route('admin.companies.store'), [
        'name' => 'Sem Plano', 'legal_name' => 'Sem Plano Ltda', 'cnpj' => '11222333000181',
        'admin_name' => 'Ana', 'admin_email' => 'ana@semplano.test',
    ])->assertSessionHasErrors('plan');
});

it('gives a new company the chosen plan from the first screen', function () {
    $this->actingAs(platformAdmin())->post(route('admin.companies.store'), [
        'name' => 'Com Plano', 'legal_name' => 'Com Plano Ltda', 'cnpj' => '45723174000110',
        'admin_name' => 'Ana', 'admin_email' => 'ana@complano.test', 'plan' => 'diamond',
    ])->assertSessionHasNoErrors();

    $company = Company::where('cnpj', '45723174000110')->firstOrFail();

    expect(manualPlanOf($company))->toBe('diamond')
        ->and(app(PlanService::class)->resolve($company)['plan'])->toBe('diamond');
});

it('shows the Admin the current plan and its limits on the company settings screen', function () {
    $admin = companyAdminFor();
    app(PlanManager::class)->createManual($admin->company, 'gold');

    $this->actingAs($admin)->get(route('settings.company.edit'))
        ->assertOk()
        ->assertSee('Plano atual: Gold.', false)
        ->assertSee('1 de 5', false);
});
