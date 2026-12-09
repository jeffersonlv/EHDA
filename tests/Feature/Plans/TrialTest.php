<?php

use App\Models\Company;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Services\Finance\FinanceReport;
use App\Services\Plans\PlanManager;
use App\Services\Plans\PlanService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;

/*
| A04/A06 (RA24–RA26): teste grátis de 1 mês no Diamond, criado com a empresa, sem cartão. No vencimento,
| o plano escolhido começa a cobrar; sem plano agendado, a empresa cai para Silver.
*/

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-01 12:00:00', 'UTC'));
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function createdWithPlan(string $plan, string $cnpj): Company
{
    test()->actingAs(platformAdmin())->post(route('admin.companies.store'), [
        'name' => 'Teste '.$cnpj, 'legal_name' => 'Teste '.$cnpj.' Ltda', 'cnpj' => $cnpj,
        'admin_name' => 'Ana', 'admin_email' => 'ana'.$cnpj.'@teste.test', 'plan' => $plan,
    ])->assertSessionHasNoErrors();

    return Company::where('cnpj', $cnpj)->firstOrFail();
}

it('starts a one-month Diamond trial with the company and schedules the chosen plan', function () {
    $company = createdWithPlan('gold', '45723174000110');

    expect(app(PlanService::class)->resolve($company)['plan'])->toBe('diamond')
        ->and(Subscription::ofCompany($company)->where('status', 'trialing')->value('trial_ends_on')?->toDateString())->toBe('2027-04-01')
        ->and(Subscription::ofCompany($company)->where('status', 'scheduled')->value('plan'))->toBe('gold')
        ->and(SubscriptionEvent::where('company_id', $company->getKey())->where('type', 'trial_started')->exists())->toBeTrue();
});

it('starts charging the scheduled plan when the trial ends', function () {
    $company = createdWithPlan('gold', '45723174000200');

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-04-02 09:00:00', 'UTC'));
    Artisan::call('ehda:finance-events');

    expect(app(PlanService::class)->resolve($company)['plan'])->toBe('gold')
        ->and(Subscription::ofCompany($company)->where('status', 'active')->value('plan'))->toBe('gold')
        ->and(SubscriptionEvent::where('company_id', $company->getKey())->where('type', 'trial_ended')->exists())->toBeTrue()
        ->and(app(FinanceReport::class)->compute('2027-04')['mrr_end'])->toBe(7900);
});

it('falls back to Silver at the end of the trial when no plan was scheduled', function () {
    $company = Company::factory()->create();
    app(PlanManager::class)->startTrial($company, CarbonImmutable::parse('2027-02-01 10:00:00', 'UTC'));

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-03 09:00:00', 'UTC'));
    Artisan::call('ehda:finance-events');

    expect(app(PlanService::class)->resolve($company)['plan'])->toBe('silver');
});

it('lets the admin change the plan that starts after the trial without changing the trial plan', function () {
    $company = createdWithPlan('gold', '45723174000382');
    $admin = platformAdmin();

    $this->actingAs($admin)->post(route('admin.companies.plan', $company), ['plan' => 'silver'])->assertSessionHasNoErrors();

    expect(app(PlanService::class)->resolve($company)['plan'])->toBe('diamond')
        ->and(Subscription::ofCompany($company)->where('status', 'scheduled')->value('plan'))->toBe('silver')
        ->and(Subscription::ofCompany($company)->where('status', 'scheduled')->count())->toBe(1);
});
