<?php

use App\Models\AuditLog;
use App\Models\Company;

it('edits the alert days and timezone of the own company and audits before/after', function () {
    $a = companyAdminFor();
    $b = companyAdminFor();
    $b->company->updateSettings(['document_alert_days' => 45, 'timezone' => 'America/Manaus']);

    $this->actingAs($a)->get(route('settings.company.edit'))->assertOk()->assertSee('Razão social')->assertSee($a->company->formattedCnpj());
    $this->actingAs($a)->put(route('settings.company.update'), ['document_alert_days' => 15, 'timezone' => 'America/Fortaleza', 'company_id' => $b->company_id, 'name' => 'Invadida', 'cnpj' => '00000000000000'])
        ->assertSessionHasNoErrors();

    $a->company->refresh();
    $log = AuditLog::where('action', 'company.settings_updated')->latest('id')->firstOrFail();

    expect($a->company->documentAlertDays())->toBe(15)
        ->and($a->company->timezone())->toBe('America/Fortaleza')
        ->and($a->company->name)->not->toBe('Invadida')
        ->and($log->company_id)->toBe($a->company_id)
        ->and($log->meta['after'])->toBe(['document_alert_days' => 15, 'timezone' => 'America/Fortaleza', 'input_formatting' => false, 'default_tax_pct' => null])
        ->and($log->meta['before']['document_alert_days'])->toBe(30)
        ->and(Company::find($b->company_id)->documentAlertDays())->toBe(45)
        ->and(Company::find($b->company_id)->timezone())->toBe('America/Manaus');
});

it('validates the company settings', function (array $body) {
    $a = companyAdminFor();

    $this->actingAs($a)->put(route('settings.company.update'), $body)->assertSessionHasErrors();
    expect($a->company->fresh()->documentAlertDays())->toBe(30);
})->with([
    'zero days' => [['document_alert_days' => 0, 'timezone' => 'America/Sao_Paulo']],
    'too many days' => [['document_alert_days' => 366, 'timezone' => 'America/Sao_Paulo']],
    'not a number' => [['document_alert_days' => 'x', 'timezone' => 'America/Sao_Paulo']],
    'bad timezone' => [['document_alert_days' => 30, 'timezone' => 'Marte/Olympus']],
]);
