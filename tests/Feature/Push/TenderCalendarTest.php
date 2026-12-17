<?php

use App\Enums\TenderStatus;
use App\Models\Company;
use App\Models\Tender;
use App\Models\User;
use App\Services\Tenders\TenderCalendar;
use Carbon\CarbonImmutable;

/*
| Lembrete de sessão para a agenda (Google Agenda e arquivo .ics): horário UTC correto, sem dados do órgão
| no convite, e só para quem pode ver o edital (outra empresa => 404).
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-02 08:30:00', 'America/Sao_Paulo'));
});

function calendarTender(Company $company, string $tag): Tender
{
    $w = cadastrosFor($company, $tag);

    return Tender::factory()->forPublicBody($w['publicBody'])->create([
        'number' => "CAL {$tag}",
        'session_at' => CarbonImmutable::parse('2026-12-10 13:30:00', 'America/Sao_Paulo')->utc(),
        'status' => TenderStatus::Scheduled,
        'status_pending' => false,
    ]);
}

it('gera o .ics com o horário da sessão em UTC e aviso antes', function () {
    $company = Company::factory()->create();
    $tender = calendarTender($company, 'A');
    $user = User::factory()->companyAdmin()->create(['company_id' => $company->id]);

    $response = $this->actingAs($user)->get(route('tenders.calendar', $tender));

    $response->assertOk();
    $response->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
    $body = $response->getContent();
    expect($body)->toContain('DTSTART:20261210T163000Z')
        ->toContain('SUMMARY:Sessão do edital CAL A')
        ->toContain('TRIGGER:-PT1H');
});

it('gera o link do Google Agenda com o mesmo horário em UTC', function () {
    $company = Company::factory()->create();
    $tender = calendarTender($company, 'G');

    $url = TenderCalendar::googleUrl($tender);

    expect($url)->toStartWith('https://calendar.google.com/calendar/render?')
        ->toContain('dates=20261210T163000Z%2F20261210T173000Z');
});

it('não expõe o nome do órgão no convite', function () {
    $company = Company::factory()->create();
    $tender = calendarTender($company, 'O');

    expect(TenderCalendar::ics($tender))->not->toContain('Órgão O');
});

it('dá 404 no lembrete de edital de outra empresa', function () {
    $a = Company::factory()->create();
    $b = Company::factory()->create();
    $tender = calendarTender($a, 'X');
    $intruso = User::factory()->companyAdmin()->create(['company_id' => $b->id]);

    $this->actingAs($intruso)->get(route('tenders.calendar', $tender))->assertNotFound();
});
