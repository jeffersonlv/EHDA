<?php

use App\Models\Company;
use App\Support\CompanyClock;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

/*
| M2 — conversão única de fuso (plano 5.3, D3). Company em memória: não precisa de banco.
*/

function clockCompany(string $timezone): Company
{
    $company = new Company;
    $company->settings = ['timezone' => $timezone];

    return $company;
}

it('converts the local date and time of São Paulo to UTC, crossing the day', function () {
    expect(CompanyClock::toUtc('2026-12-09', '23:30', clockCompany('America/Sao_Paulo'))->format('Y-m-d H:i:s e'))
        ->toBe('2026-12-10 02:30:00 UTC');
});

it('uses the company timezone (Manaus is one hour behind São Paulo)', function () {
    expect(CompanyClock::toUtc('2026-12-09', '10:00', clockCompany('America/Manaus'))->format('H:i'))->toBe('14:00')
        ->and(CompanyClock::toUtc('2026-12-09', '10:00', clockCompany('America/Sao_Paulo'))->format('H:i'))->toBe('13:00');
});

it('refuses a time that does not exist (spring forward gap)', function () {
    try {
        CompanyClock::toUtc('2027-03-14', '02:30', clockCompany('America/New_York'));
        $this->fail('Esperava ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors())->toBe(['session_time' => ['Esse horário não existe no fuso da empresa (mudança de horário de verão).']]);
    }
});

it('keeps the first occurrence of an ambiguous time (fall back)', function () {
    expect(CompanyClock::toUtc('2027-11-07', '01:30', clockCompany('America/New_York'))->format('Y-m-d H:i'))->toBe('2027-11-07 05:30');
});

it('returns the local day boundaries in UTC', function () {
    $company = clockCompany('America/Sao_Paulo');

    expect(CompanyClock::startOfDayUtc('2026-12-31', $company)->format('Y-m-d H:i:s'))->toBe('2026-12-31 03:00:00')
        ->and(CompanyClock::endOfDayUtc('2026-12-31', $company)->format('Y-m-d H:i:s'))->toBe('2027-01-01 02:59:59')
        ->and(CompanyClock::toLocal(CompanyClock::toUtc('2026-12-09', '23:30', $company), $company)->format('d/m/Y H:i'))->toBe('09/12/2026 23:30');
});
