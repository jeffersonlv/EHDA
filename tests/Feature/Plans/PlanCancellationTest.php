<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Services\Plans\PlanService;
use Carbon\CarbonImmutable;

/*
| Cancelamento pelo Admin da própria empresa: agora (vai para o plano básico) ou no vencimento, sem tolerância.
*/

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function companyWithManualPlan(string $endsOn): Company
{
    $company = Company::factory()->create();

    (new Subscription)->forceFill([
        'company_id' => $company->getKey(),
        'plan' => 'diamond',
        'status' => 'active',
        'source' => 'manual',
        'current_period_end' => CarbonImmutable::parse($endsOn.' 23:59:59', 'America/Sao_Paulo')->utc(),
    ])->save();

    return $company;
}

it('cancels now and moves the company to the basic plan', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 12:00:00', 'America/Sao_Paulo'));
    $company = companyWithManualPlan('2027-06-30');

    $this->actingAs(companyAdminFor($company))
        ->post(route('settings.company.plan.cancel'), ['mode' => 'now'])
        ->assertRedirect(route('settings.company.edit'));

    expect(Subscription::ofCompany($company)->where('source', 'manual')->value('status'))->toBe('canceled')
        ->and(app(PlanService::class)->resolve($company)['plan'])->toBe('silver')
        ->and(SubscriptionEvent::where('company_id', $company->getKey())->where('type', 'canceled')->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'plan.canceled')->where('company_id', $company->getKey())->exists())->toBeTrue();
});

it('keeps the plan until the end date without renewal, then drops it without the 10-day tolerance', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-06-01 12:00:00', 'America/Sao_Paulo'));
    $company = companyWithManualPlan('2027-06-30');

    $this->actingAs(companyAdminFor($company))
        ->post(route('settings.company.plan.cancel'), ['mode' => 'period_end'])
        ->assertRedirect(route('settings.company.edit'));

    expect(Subscription::ofCompany($company)->where('source', 'manual')->value('cancel_at_period_end'))->toBeTrue()
        ->and(app(PlanService::class)->resolve($company)['plan'])->toBe('diamond');

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-07-02 12:00:00', 'America/Sao_Paulo'));

    expect(app(PlanService::class)->resolve($company)['plan'])->toBe('silver')
        ->and(app(PlanService::class)->exportsBlocked($company))->toBeFalse();
});

it('keeps the normal 10-day tolerance when the plan simply expires without cancellation', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-07-02 12:00:00', 'America/Sao_Paulo'));
    $company = companyWithManualPlan('2027-06-30');

    expect(app(PlanService::class)->resolve($company)['plan'])->toBe('diamond')
        ->and(app(PlanService::class)->exportsBlocked($company))->toBeTrue();
});

it('lets the admin of one company cancel only its own plan', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 12:00:00', 'America/Sao_Paulo'));
    $mine = companyWithManualPlan('2027-06-30');
    $other = companyWithManualPlan('2027-06-30');

    $this->actingAs(companyAdminFor($mine))
        ->post(route('settings.company.plan.cancel'), ['mode' => 'now'])
        ->assertRedirect(route('settings.company.edit'));

    expect(Subscription::ofCompany($other)->where('source', 'manual')->value('status'))->toBe('active')
        ->and(app(PlanService::class)->resolve($other)['plan'])->toBe('diamond');
});

it('refuses cancellation for a member who is not the company admin', function () {
    $company = companyWithManualPlan('2027-06-30');

    $this->actingAs(memberFor($company, Role::KEY_OPERATOR))
        ->post(route('settings.company.plan.cancel'), ['mode' => 'now'])
        ->assertForbidden();

    expect(Subscription::ofCompany($company)->where('source', 'manual')->value('status'))->toBe('active');
});

it('undoes a scheduled cancellation while the plan is still in force', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 12:00:00', 'America/Sao_Paulo'));
    $company = companyWithManualPlan('2027-06-30');
    $admin = companyAdminFor($company);

    $this->actingAs($admin)->post(route('settings.company.plan.cancel'), ['mode' => 'period_end']);
    $this->actingAs($admin)->post(route('settings.company.plan.cancel.undo'))->assertRedirect(route('settings.company.edit'));

    expect(Subscription::ofCompany($company)->where('source', 'manual')->value('cancel_at_period_end'))->toBeFalse()
        ->and(AuditLog::where('action', 'plan.cancel_undone')->where('company_id', $company->getKey())->exists())->toBeTrue();
});

it('refuses to undo after the plan has already ended', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-06-01 12:00:00', 'America/Sao_Paulo'));
    $company = companyWithManualPlan('2027-06-30');
    $admin = companyAdminFor($company);

    $this->actingAs($admin)->post(route('settings.company.plan.cancel'), ['mode' => 'period_end']);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-07-02 12:00:00', 'America/Sao_Paulo'));

    $this->actingAs($admin)->post(route('settings.company.plan.cancel.undo'))->assertSessionHasErrors('plan');
    expect(Subscription::ofCompany($company)->where('source', 'manual')->value('cancel_at_period_end'))->toBeTrue();
});

it('does not let another company undo the cancellation', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 12:00:00', 'America/Sao_Paulo'));
    $mine = companyWithManualPlan('2027-06-30');
    $other = companyWithManualPlan('2027-06-30');

    $this->actingAs(companyAdminFor($mine))->post(route('settings.company.plan.cancel'), ['mode' => 'period_end']);
    $this->actingAs(companyAdminFor($other))->post(route('settings.company.plan.cancel.undo'))->assertSessionHasErrors('plan');

    expect(Subscription::ofCompany($mine)->where('source', 'manual')->value('cancel_at_period_end'))->toBeTrue();
});
