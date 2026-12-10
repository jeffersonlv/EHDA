<?php

use App\Models\Company;
use App\Models\Subscription;
use Carbon\CarbonImmutable;

/*
| Vencimento informado pela plataforma durante o teste muda o fim do teste; sem data, o teste não muda.
*/

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function companyInTrial(string $endsOn): Company
{
    $company = Company::factory()->create();

    (new Subscription)->forceFill([
        'company_id' => $company->getKey(),
        'plan' => 'diamond',
        'status' => 'trialing',
        'source' => 'manual',
        'trial_ends_on' => $endsOn,
    ])->save();

    return $company;
}

it('moves the trial end to the date entered during the trial and schedules the chosen plan', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-01 12:00:00', 'America/Sao_Paulo'));
    $company = companyInTrial('2027-03-31');

    $this->actingAs(platformAdmin())
        ->post(route('admin.companies.plan', $company), ['plan' => 'gold', 'ends_on' => '2027-06-30'])
        ->assertSessionHasNoErrors();

    expect(Subscription::ofCompany($company)->where('status', 'trialing')->value('trial_ends_on')?->toDateString())->toBe('2027-06-30')
        ->and(Subscription::ofCompany($company)->where('status', 'scheduled')->value('plan'))->toBe('gold');
});

it('keeps the trial end when no date is entered during the trial', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-01 12:00:00', 'America/Sao_Paulo'));
    $company = companyInTrial('2027-03-31');

    $this->actingAs(platformAdmin())
        ->post(route('admin.companies.plan', $company), ['plan' => 'gold'])
        ->assertSessionHasNoErrors();

    expect(Subscription::ofCompany($company)->where('status', 'trialing')->value('trial_ends_on')?->toDateString())->toBe('2027-03-31');
});
