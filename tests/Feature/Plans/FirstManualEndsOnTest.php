<?php

use App\Models\Company;
use App\Models\Subscription;
use Carbon\CarbonImmutable;

/*
| Empresa sem assinatura manual anterior: o mesmo plano aceita a primeira data de vencimento;
| sem data, a plataforma pede a data com a mensagem certa.
*/

afterEach(function () {
    CarbonImmutable::setTestNow();
});

it('accepts the first manual end date for the same plan when the company has no previous manual plan', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 12:00:00', 'America/Sao_Paulo'));
    $company = Company::factory()->create();

    $this->actingAs(platformAdmin())
        ->post(route('admin.companies.plan', $company), ['plan' => 'diamond', 'ends_on' => '2027-06-30'])
        ->assertSessionHasNoErrors();

    $manual = Subscription::ofCompany($company)->where('source', 'manual')->where('status', 'active')->first();

    expect($manual)->not->toBeNull()
        ->and($manual->plan)->toBe('diamond')
        ->and($manual->current_period_end?->setTimezone('America/Sao_Paulo')->toDateString())->toBe('2027-06-30');
});

it('asks for the new end date when the same plan is sent without one', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 12:00:00', 'America/Sao_Paulo'));
    $company = Company::factory()->create();

    $this->actingAs(platformAdmin())
        ->post(route('admin.companies.plan', $company), ['plan' => 'diamond'])
        ->assertSessionHasErrors(['plan' => 'Para renovar o mesmo plano, informe a nova data de vencimento. Para subir, escolha um plano maior.']);
});
