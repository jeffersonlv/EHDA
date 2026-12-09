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
