<?php

use App\Models\Company;
use App\Models\PublicBody;
use App\Models\Tender;
use Carbon\CarbonImmutable;

/*
| Prazo da sessão na lista de editais: "encerra em x" ou "terminou há x", em dias ou horas.
*/

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->company->updateSettings(['timezone' => 'America/Sao_Paulo']);
    $this->publicBody = PublicBody::factory()->create(['company_id' => $this->company->id]);
    $this->admin = companyAdminFor($this->company);
});

it('computes the countdown in days or hours, before and after the session', function (CarbonImmutable $sessionAt, bool $passed, string $unit, int $amount) {
    $tender = new Tender;
    $tender->session_at = $sessionAt;
    $now = CarbonImmutable::parse('2027-01-01 12:00:00', 'UTC');

    expect($tender->sessionCountdown($now))->toBe(['passed' => $passed, 'unit' => $unit, 'amount' => $amount]);
})->with([
    'in 3 days' => [CarbonImmutable::parse('2027-01-04 12:00:00', 'UTC'), false, 'days', 3],
    'in exactly 1 day' => [CarbonImmutable::parse('2027-01-02 12:00:00', 'UTC'), false, 'days', 1],
    'in 5 hours' => [CarbonImmutable::parse('2027-01-01 17:00:00', 'UTC'), false, 'hours', 5],
    'in 30 minutes' => [CarbonImmutable::parse('2027-01-01 12:30:00', 'UTC'), false, 'hours', 0],
    'ended 2 hours ago' => [CarbonImmutable::parse('2027-01-01 10:00:00', 'UTC'), true, 'hours', 2],
    'ended 2 days ago' => [CarbonImmutable::parse('2026-12-30 12:00:00', 'UTC'), true, 'days', 2],
]);

it('shows "encerra em" for an open session and "terminou há" for a finished one in the list', function () {
    Tender::factory()->forPublicBody($this->publicBody)->create([
        'number' => 'PE 501/2026',
        'session_at' => now()->addDays(3)->addMinutes(5),
    ]);
    Tender::factory()->forPublicBody($this->publicBody)->create([
        'number' => 'PE 502/2026',
        'session_at' => now()->subHours(2),
    ]);
    Tender::factory()->forPublicBody($this->publicBody)->create([
        'number' => 'PE 503/2026',
        'session_at' => now()->addMinutes(30),
    ]);

    $this->actingAs($this->admin)->get(route('tenders.index'))->assertOk()
        ->assertSee('encerra em 3 dias')
        ->assertSee('terminou há 2 horas')
        ->assertSee('encerra em menos de 1 hora');
});
