<?php

use App\Models\Company;
use App\Services\Documents\DocumentStorage;
use App\Services\Plans\PlanManager;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/*
| A04/A06: plano sem upload recusa o envio com aviso que leva ao plano pago (RA12). Dentro dos 10 dias de atraso,
| a empresa mantém o plano pago (RA32), então o envio continua liberado até a suspensão.
*/

it('refuses uploads on the Silver plan and points to a paid plan', function () {
    $company = Company::factory()->create();
    app(PlanManager::class)->createManual($company, 'silver');

    try {
        app(DocumentStorage::class)->ensureQuota($company, 1000);
        $this->fail('Plano Silver deveria recusar o envio.');
    } catch (ValidationException $e) {
        expect($e->errors()['file'][0])->toContain('Gold');
    }
});

it('keeps the paid plan upload-enabled during the 10-day grace period', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-15 12:00:00', 'UTC'));
    $company = Company::factory()->create();
    app(PlanManager::class)->createManual($company, 'gold', CarbonImmutable::parse('2027-03-10', 'UTC'));

    app(DocumentStorage::class)->ensureQuota($company, 1000);

    expect(true)->toBeTrue();
    CarbonImmutable::setTestNow();
});
