<?php

use App\Enums\CompanyStatus;
use App\Models\Company;
use App\Models\Subscription;
use App\Services\Plans\PlanManager;
use App\Services\Plans\PlanService;

/*
| A04a restante: vitrine "Conectar IA" (RA22) e suspensão automática por past_due (RA3 revista).
*/

function pastDueCompany(string $since, string $status = 'active'): Company
{
    $company = Company::factory()->create(['status' => $status]);
    $subscription = new Subscription(['plan' => 'gold', 'status' => 'past_due', 'source' => 'stripe', 'past_due_since' => $since]);
    $subscription->company_id = $company->getKey();
    $subscription->save();

    return $company;
}

it('shows the blocked Connect IA entry to plans without MCP and hides it on the IA plan', function () {
    $admin = companyAdminFor();
    app(PlanManager::class)->createManual($admin->company, 'gold');

    $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertSee('Conectar IA');

    auth()->forgetUser();
    $ia = companyAdminFor();
    app(PlanManager::class)->createManual($ia->company, 'ia');

    $this->actingAs($ia)->get(route('dashboard'))->assertOk()->assertDontSee('Conectar IA');
});

it('suspends a company 11 days past due, keeps the contracted plan and leaves others alone', function () {
    $late = pastDueCompany(now()->subDays(11)->toDateTimeString());
    $within = pastDueCompany(now()->subDays(9)->toDateTimeString());
    $alreadySuspended = pastDueCompany(now()->subDays(20)->toDateTimeString(), 'suspended');

    $this->artisan('ehda:suspend-overdue-companies')->assertSuccessful();

    expect($late->refresh()->status)->toBe(CompanyStatus::Suspended)
        ->and(app(PlanService::class)->resolve($late)['plan'])->toBe('gold')
        ->and($within->refresh()->status)->toBe(CompanyStatus::Active)
        ->and($alreadySuspended->refresh()->status)->toBe(CompanyStatus::Suspended);
});

function manualPlanEnded(string $plan, string $endedAt): Company
{
    $company = Company::factory()->create();
    $subscription = new Subscription(['plan' => $plan, 'status' => 'active', 'source' => 'manual', 'current_period_end' => $endedAt]);
    $subscription->company_id = $company->getKey();
    $subscription->save();

    return $company;
}

it('blocks exports for 10 days after a manual plan ends and keeps the plan', function () {
    $service = app(PlanService::class);
    $within = manualPlanEnded('gold', now()->subDays(8)->toDateTimeString());

    expect($service->exportsBlocked($within))->toBeTrue()
        ->and($service->resolve($within)['plan'])->toBe('gold')
        ->and($service->resolve($within)['suspended'])->toBeFalse();
});

it('suspends a manual plan on the 11th day after it ends, keeping the contracted plan', function () {
    $late = manualPlanEnded('gold', now()->subDays(11)->toDateTimeString());

    $this->artisan('ehda:suspend-overdue-companies')->assertSuccessful();

    expect($late->refresh()->status)->toBe(CompanyStatus::Suspended)
        ->and(app(PlanService::class)->resolve($late)['plan'])->toBe('gold');
});

it('lets the platform renew the same plan only with a new due date, and sets it at the end of the local day', function () {
    $company = manualPlanEnded('gold', now()->subDays(3)->toDateTimeString());
    $platform = platformAdmin();
    $due = now()->addDays(30)->toDateString();

    $this->actingAs($platform)->post(route('admin.companies.plan', $company), ['plan' => 'gold'])->assertSessionHasErrors('plan');
    $this->actingAs($platform)->post(route('admin.companies.plan', $company), ['plan' => 'gold', 'ends_on' => $due])->assertSessionHasNoErrors();

    $current = Subscription::ofCompany($company)->where('status', 'active')->firstOrFail();

    expect($current->current_period_end->setTimezone($company->timezone())->format('Y-m-d H:i'))->toBe($due.' 23:59')
        ->and(app(PlanService::class)->resolve($company)['plan'])->toBe('gold')
        ->and(app(PlanService::class)->exportsBlocked($company))->toBeFalse();
});

it('refuses CSV exports during the grace period and allows them again after renewal', function () {
    $admin = companyAdminFor();
    $subscription = new Subscription(['plan' => 'gold', 'status' => 'active', 'source' => 'manual', 'current_period_end' => now()->subDays(2)->toDateTimeString()]);
    $subscription->company_id = $admin->company_id;
    $subscription->save();

    auth()->forgetUser();
    $this->actingAs($admin)->get(route('documents.export'))->assertSessionHasErrors('export');

    $renewed = new Subscription(['plan' => 'gold', 'status' => 'active', 'source' => 'manual', 'current_period_end' => now()->addDays(30)->toDateTimeString()]);
    $renewed->company_id = $admin->company_id;
    $renewed->save();
    Subscription::ofCompany($admin->company)->where('id', $subscription->id)->update(['status' => 'canceled']);

    $this->actingAs($admin)->get(route('documents.export'))->assertOk();
});
