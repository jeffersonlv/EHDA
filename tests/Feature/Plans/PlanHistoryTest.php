<?php

use App\Models\Company;
use App\Models\SubscriptionEvent;
use Carbon\CarbonImmutable;

/*
| Histórico de planos na tela Plano da empresa: só eventos da própria empresa, do mais recente ao mais antigo.
*/

afterEach(function () {
    CarbonImmutable::setTestNow();
});

it('lists only the company plan events, newest first', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 12:00:00', 'America/Sao_Paulo'));
    $platform = platformAdmin();
    $company = Company::factory()->create();
    $other = Company::factory()->create();

    $this->actingAs($platform)->post(route('admin.companies.plan', $company), ['plan' => 'diamond', 'ends_on' => '2027-01-31'])->assertSessionHasNoErrors();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-20 12:00:00', 'America/Sao_Paulo'));
    $this->actingAs($platform)->post(route('admin.companies.plan', $company), ['plan' => 'diamond', 'ends_on' => '2027-02-28'])->assertSessionHasNoErrors();
    $this->actingAs($platform)->post(route('admin.companies.plan', $other), ['plan' => 'diamond', 'ends_on' => '2027-01-31'])->assertSessionHasNoErrors();

    $response = $this->actingAs($platform)->get(route('admin.companies.plan.edit', $company))
        ->assertOk()
        ->assertSee('Histórico de planos');

    $history = $response->viewData('history');

    expect($history)->toHaveCount(3)
        ->and($history->first()['date'])->toBe('20/12/2026')
        ->and($history->first()['event'])->toBe('Renovação')
        ->and($history->get(1)['event'])->toBe('Cancelado')
        ->and($history->get(1)['until'])->toBe('20/12/2026')
        ->and($history->last()['event'])->toBe('Renovação')
        ->and($history->first()['plan'])->toBe('Diamond')
        ->and($history->first()['until'])->toBe('28/02/2027')
        ->and(SubscriptionEvent::where('company_id', $company->getKey())->count())->toBe(3);
});

it('shows the empty state when the company has no plan events', function () {
    $company = Company::factory()->create();

    $this->actingAs(platformAdmin())->get(route('admin.companies.plan.edit', $company))
        ->assertOk()
        ->assertSee('Nenhuma troca de plano registrada.');
});
