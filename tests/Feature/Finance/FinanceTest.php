<?php

use App\Mail\FinanceAlert;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\FinanceSnapshot;
use App\Models\PlatformExpense;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Services\Finance\FinanceReport;
use App\Services\Finance\SubscriptionEvents;
use App\Services\Plans\PlanManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

/*
| A06a/A06b: acesso só do admin da plataforma, histórico, movimentos, saídas, estornos, fotografia mensal.
*/

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-15 12:00:00', 'UTC'));
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function billedCompany(string $plan, string $cycle, int $amount, string $since = '2027-01-10 10:00:00'): Company
{
    $company = Company::factory()->create();
    CarbonImmutable::setTestNow(CarbonImmutable::parse($since, 'UTC'));
    app(PlanManager::class)->createManual($company, $plan, null, ['billing_cycle' => $cycle, 'amount_cents' => $amount]);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-15 12:00:00', 'UTC'));

    return $company;
}

it('denies the finance area to company users with a 404, even company admins', function () {
    $company = Company::factory()->create();
    $user = companyAdminFor($company);

    $this->actingAs($user)->get(route('admin.finance.index'))->assertNotFound();
    $this->actingAs($user)->get(route('admin.finance.index', ['format' => 'csv']))->assertNotFound();
});

it('shows MRR, movements and the net cascade to the platform admin and audits the view', function () {
    billedCompany('silver', 'monthly', 4900, '2027-01-10 10:00:00');
    billedCompany('gold', 'annual', 79000, '2026-06-01 10:00:00');
    $legacy = Company::factory()->create();
    app(PlanManager::class)->createManual($legacy, 'diamond', null, ['billing_mode' => 'exempt', 'exempt_reason' => 'Legado']);

    $response = $this->actingAs(platformAdmin())->get(route('admin.finance.index', ['month' => '2027-03']));

    $response->assertOk()->assertSee('R$ 114,83');
    $this->actingAs(platformAdmin())->get(route('admin.finance.index', ['month' => '2027-03', 'tab' => 'assinaturas']))
        ->assertOk()->assertSee('Sem cobrança');
    expect(AuditLog::where('action', 'platform.finance_viewed')->exists())->toBeTrue();

    $report = app(FinanceReport::class)->compute('2027-03');
    expect($report['mrr_end'])->toBe(4900 + 6583)
        ->and($report['active_companies'])->toBe(2);
});

it('treats an upgrade as expansion, not churn, even though the old row is closed', function () {
    $company = billedCompany('silver', 'monthly', 4900, '2027-01-10 10:00:00');

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-02-10 10:00:00', 'UTC'));
    app(PlanManager::class)->raise($company, 'gold', null, ['amount_cents' => 7900]);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-15 12:00:00', 'UTC'));

    $february = app(FinanceReport::class)->compute('2027-02');

    expect($february['movements']['expansion'])->toBe(3000)
        ->and($february['movements']['churn'])->toBe(0)
        ->and($february['movements']['delta'])->toBe(3000)
        ->and($february['mrr_end'])->toBe(7900);
});

it('keeps legacy companies without charge out of MRR', function () {
    $legacy = Company::factory()->create();
    app(PlanManager::class)->createManual($legacy, 'diamond', null, ['billing_mode' => 'exempt', 'exempt_reason' => 'Acordo']);

    expect(app(FinanceReport::class)->compute('2027-03')['mrr_end'])->toBe(0);
});

it('lets the admin record expenses and reverse them without touching the closed month (RF13)', function () {
    $platform = platformAdmin();

    $this->actingAs($platform)->post(route('admin.finance.expenses.store'), [
        'category' => 'tax', 'description' => 'Simples', 'amount' => '1.000,00',
        'incurred_on' => '2027-01-20', 'recurrence' => 'monthly',
    ])->assertSessionHasNoErrors();

    $report = app(FinanceReport::class);
    expect($report->expensesIn('2027-02')['total'])->toBe(100000);

    FinanceSnapshot::query()->create(['month' => '2027-02-01', 'data' => $report->compute('2027-02'), 'created_at' => now()]);

    $expense = PlatformExpense::query()->firstOrFail();
    $this->actingAs($platform)->post(route('admin.finance.expenses.reverse', $expense))->assertSessionHasNoErrors();

    expect(PlatformExpense::count())->toBe(2)
        ->and($expense->fresh()->amount_cents)->toBe(100000)
        ->and($report->month('2027-02')['expenses'])->toBe(100000)
        ->and($report->compute('2027-03')['expenses'])->toBe(0);

    $this->actingAs($platform)->post(route('admin.finance.expenses.reverse', PlatformExpense::query()->where('adjusts_expense_id', $expense->id)->firstOrFail()))->assertNotFound();
});

it('computes net result from payments, fees and the tax rule in force', function () {
    $platform = platformAdmin();
    $company = billedCompany('silver', 'monthly', 4900);

    $this->actingAs($platform)->post(route('admin.finance.payments.store'), [
        'company' => $company->uuid, 'amount' => '49,00', 'fee' => '1,47', 'paid_at' => '2027-03-05',
    ])->assertSessionHasNoErrors();

    $this->actingAs($platform)->post(route('admin.finance.tax.store'), [
        'rate' => '6', 'effective_from' => '2027-01-01',
    ])->assertSessionHasNoErrors();

    $report = app(FinanceReport::class)->compute('2027-03');

    expect($report['realized'])->toBe(4900)
        ->and($report['fee'])->toBe(147)
        ->and($report['tax'])->toBe(294)
        ->and($report['net'])->toBe(4900 - 147 - 294);
});

it('refuses a fee larger than the payment', function () {
    $company = billedCompany('silver', 'monthly', 4900);

    $this->actingAs(platformAdmin())->post(route('admin.finance.payments.store'), [
        'company' => $company->uuid, 'amount' => '10,00', 'fee' => '20,00', 'paid_at' => '2027-03-05',
    ])->assertSessionHasErrors('fee');
});

it('writes a monthly snapshot once and keeps it when later events arrive', function () {
    $company = billedCompany('silver', 'monthly', 4900, '2027-01-10 10:00:00');

    Artisan::call('ehda:finance-snapshot', ['month' => '2027-02']);
    Artisan::call('ehda:finance-snapshot', ['month' => '2027-02']);

    expect(FinanceSnapshot::count())->toBe(1);
    $frozen = FinanceSnapshot::first()->data['mrr_end'];

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-02 09:00:00', 'UTC'));
    app(PlanManager::class)->raise($company, 'gold', null, ['amount_cents' => 7900]);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-15 12:00:00', 'UTC'));

    expect(app(FinanceReport::class)->month('2027-02')['mrr_end'])->toBe($frozen)
        ->and(app(FinanceReport::class)->compute('2027-02')['mrr_end'])->toBe($frozen);
});

it('records automatic suspension once, 11 days after a manual plan ends', function () {
    $company = billedCompany('silver', 'monthly', 4900, '2027-01-10 10:00:00');
    Subscription::ofCompany($company)->update(['current_period_end' => '2027-03-01 23:59:59']);

    Artisan::call('ehda:finance-events');
    Artisan::call('ehda:finance-events');

    expect(SubscriptionEvent::where('company_id', $company->getKey())->where('type', 'suspended')->count())->toBe(1)
        ->and(app(FinanceReport::class)->compute('2027-03')['mrr_end'])->toBe(0);
});

it('exports subscriptions as CSV only to the platform admin and audits it', function () {
    billedCompany('gold', 'annual', 79000);

    $this->actingAs(platformAdmin())->get(route('admin.finance.index', ['format' => 'csv']))
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8');

    expect(AuditLog::where('action', 'platform.finance_exported')->exists())->toBeTrue();
});

it('shows the 12-month projection with the contracted and base scenarios', function () {
    billedCompany('silver', 'monthly', 4900);

    $response = $this->actingAs(platformAdmin())->get(route('admin.finance.index', ['churn_bp' => 0, 'new_per_month' => 0, 'tab' => 'projecao']));

    $response->assertOk()->assertSee('Projeção de 12 meses');
    $projection = app(FinanceReport::class)->projection(CarbonImmutable::now('UTC'), 0, 0);
    expect(array_unique($projection['base']))->toBe([4900]);
});

it('records past_due once inside the grace period without changing MRR, then suspension (RF2)', function () {
    $company = billedCompany('silver', 'monthly', 4900, '2027-01-10 10:00:00');
    Subscription::ofCompany($company)->update(['current_period_end' => '2027-03-10 23:59:59']);

    Artisan::call('ehda:finance-events');
    Artisan::call('ehda:finance-events');

    expect(SubscriptionEvent::where('company_id', $company->getKey())->where('type', 'past_due')->count())->toBe(1)
        ->and(SubscriptionEvent::where('company_id', $company->getKey())->where('type', 'suspended')->count())->toBe(0)
        ->and(app(FinanceReport::class)->compute('2027-03')['mrr_end'])->toBe(4900);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-25 12:00:00', 'UTC'));
    Artisan::call('ehda:finance-events');

    expect(SubscriptionEvent::where('company_id', $company->getKey())->where('type', 'suspended')->count())->toBe(1)
        ->and(app(FinanceReport::class)->compute('2027-03')['mrr_end'])->toBe(0);
});

it('projects cash from the renewal dates of annual and semiannual plans', function () {
    $annual = billedCompany('gold', 'annual', 79000, '2026-06-01 10:00:00');
    $semi = billedCompany('diamond', 'semiannual', 53500, '2026-09-20 10:00:00');
    $exempt = Company::factory()->create();
    app(PlanManager::class)->createManual($exempt, 'diamond', null, ['billing_mode' => 'exempt']);

    $projection = app(FinanceReport::class)->projection(CarbonImmutable::now('UTC'));

    // Março/2027 não tem renovação; anual de junho/2026 renova em junho/2027; semestral de setembro/2026 em março/2027.
    expect($projection['cash'][0])->toBe(53500)
        ->and($projection['cash'][2])->toBe(0)
        ->and(array_sum($projection['cash']))->toBe(2 * 53500 + 79000)
        ->and(app(FinanceReport::class)->cashContracts(CarbonImmutable::now('UTC')))->toHaveCount(2);
});

it('keeps the finance e-mail alert off by default and sends it only to admins who turned the switch on', function () {
    $on = platformAdmin(['finance_alerts_mail' => true]);
    $off = platformAdmin(['finance_alerts_mail' => false]);
    expect(platformAdmin()->finance_alerts_mail)->toBeFalse();

    $company = billedCompany('silver', 'monthly', 4900, '2027-01-10 10:00:00');
    $subscription = Subscription::ofCompany($company)->firstOrFail();
    app(SubscriptionEvents::class)->record($subscription, 'canceled', 'manual', CarbonImmutable::parse('2027-02-10 10:00:00', 'UTC'));

    Mail::fake();
    Artisan::call('ehda:finance-snapshot', ['month' => '2027-02']);

    Mail::assertSent(FinanceAlert::class, fn ($mail) => $mail->hasTo($on->email));
    Mail::assertNotSent(FinanceAlert::class, fn ($mail) => $mail->hasTo($off->email));
});

it('lets an admin switch the e-mail alert on and off, audited', function () {
    $admin = platformAdmin();

    $this->actingAs($admin)->put(route('admin.finance.alerts.update'), ['finance_alerts_mail' => '1'])->assertSessionHasNoErrors();
    expect($admin->fresh()->finance_alerts_mail)->toBeTrue()
        ->and(AuditLog::where('action', 'platform.finance_alerts_toggled')->exists())->toBeTrue();

    $this->actingAs($admin)->put(route('admin.finance.alerts.update'), [])->assertSessionHasNoErrors();
    expect($admin->fresh()->finance_alerts_mail)->toBeFalse();
});

it('does not let a company user change the finance alert switch', function () {
    $user = companyAdminFor(Company::factory()->create());

    $this->actingAs($user)->put(route('admin.finance.alerts.update'), ['finance_alerts_mail' => '1'])->assertNotFound();
});

it('breaks MRR down by plan and by cycle on the screen', function () {
    billedCompany('gold', 'annual', 79000, '2026-06-01 10:00:00');

    $this->actingAs(platformAdmin())->get(route('admin.finance.index', ['month' => '2027-03']))
        ->assertOk()
        ->assertSee('MRR por plano e por ciclo')
        ->assertSee('Anual');
});

it('lets the platform admin change list prices; only new subscriptions use them', function () {
    $existing = billedCompany('silver', 'monthly', 4900, '2027-01-10 10:00:00');
    $admin = platformAdmin();

    $this->actingAs($admin)->put(route('admin.finance.prices.update'), [
        'prices' => ['silver' => ['monthly' => '59,90']],
    ])->assertSessionHasNoErrors();

    expect(PlanManager::listPriceCents('silver', 'monthly'))->toBe(5990)
        ->and(AuditLog::where('action', 'platform.plan_prices_changed')->exists())->toBeTrue()
        ->and(Subscription::ofCompany($existing)->firstOrFail()->amount_cents)->toBe(4900);

    $newCompany = Company::factory()->create();
    app(PlanManager::class)->createManual($newCompany, 'silver');
    expect(Subscription::ofCompany($newCompany)->firstOrFail()->amount_cents)->toBe(5990);
});

it('denies the price table to company users', function () {
    $user = companyAdminFor(Company::factory()->create());

    $this->actingAs($user)->put(route('admin.finance.prices.update'), ['prices' => ['silver' => ['monthly' => '1,00']]])->assertNotFound();
});

it('shows the plan as its own tab on the company screen, only to the platform admin', function () {
    $company = Company::factory()->create();
    $admin = platformAdmin();

    $this->actingAs($admin)->get(route('admin.companies.plan.edit', $company))
        ->assertOk()
        ->assertSee('Plano')
        ->assertSee(route('admin.companies.plan.edit', $company), false);

    $this->actingAs($admin)->get(route('admin.companies.edit', $company))
        ->assertOk()
        ->assertSee(route('admin.companies.plan.edit', $company), false)
        ->assertDontSee('company-plan-title');

    $this->actingAs(companyAdminFor($company))->get(route('admin.companies.plan.edit', $company))->assertNotFound();
});

it('shows the trial end date and the plan that starts charging on the Plano tab', function () {
    $company = Company::factory()->create();
    app(PlanManager::class)->startTrial($company, CarbonImmutable::parse('2027-03-01 10:00:00', 'UTC'));
    app(PlanManager::class)->scheduleAfterTrial($company, 'gold');

    $this->actingAs(platformAdmin())->get(route('admin.companies.plan.edit', $company))
        ->assertOk()
        ->assertSee('01/04/2027')
        ->assertSee('Começa a cobrar no fim do teste: Gold.');
});

it('shows each company current plan in the admin list and filters the list by plan', function () {
    $gold = Company::factory()->create(['name' => 'Empresa Ouro']);
    app(PlanManager::class)->createManual($gold, 'gold');
    $silver = Company::factory()->create(['name' => 'Empresa Prata']);
    app(PlanManager::class)->createManual($silver, 'silver');
    $admin = platformAdmin();

    $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Empresa Ouro')->assertSee('Gold');

    $this->actingAs($admin)->get(route('admin.dashboard', ['plan' => 'gold']))
        ->assertOk()
        ->assertSee('Empresa Ouro')
        ->assertDontSee('Empresa Prata');
});
