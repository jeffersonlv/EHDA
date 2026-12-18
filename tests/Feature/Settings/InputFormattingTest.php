<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Support\Money;

it('formats money and percent inputs in pt-BR by default', function () {
    $a = companyAdminFor();

    $this->actingAs($a);

    expect($a->company->inputFormattingEnabled())->toBeTrue()
        ->and(Money::input('1234.56'))->toBe('1.234,56')
        ->and(Money::inputTrim('11.20'))->toBe('11,2');
});

it('shows the stored decimal as is when formatting is off, and keeps the other company formatted', function () {
    $a = companyAdminFor();
    $b = companyAdminFor();
    $a->company->updateSettings(['input_formatting' => false]);

    $this->actingAs($a);
    expect(Money::input('1234.56'))->toBe('1234.56')
        ->and(Money::inputTrim('11.20'))->toBe('11.2');

    $this->actingAs($b);
    expect(Money::input('1234.56'))->toBe('1.234,56');
});

it('lets the company admin switch the formatting on and off, audited', function () {
    $a = companyAdminFor();

    $this->actingAs($a)->put(route('settings.company.update'), ['document_alert_days' => 30, 'timezone' => 'America/Sao_Paulo', 'input_formatting' => '0'])
        ->assertSessionHasNoErrors();
    expect(Company::find($a->company_id)->inputFormattingEnabled())->toBeFalse();

    $this->actingAs($a)->put(route('settings.company.update'), ['document_alert_days' => 30, 'timezone' => 'America/Sao_Paulo', 'input_formatting' => '1'])
        ->assertSessionHasNoErrors();
    expect(Company::find($a->company_id)->inputFormattingEnabled())->toBeTrue();

    $log = AuditLog::where('action', 'company.settings_updated')->latest('id')->firstOrFail();
    expect($log->meta['before']['input_formatting'])->toBeFalse()
        ->and($log->meta['after']['input_formatting'])->toBeTrue();
});

it('rejects a non-boolean input_formatting value', function () {
    $a = companyAdminFor();

    expect(fn () => $a->company->updateSettings(['input_formatting' => 'sim']))->toThrow(InvalidArgumentException::class);
    $this->actingAs($a)->put(route('settings.company.update'), ['document_alert_days' => 30, 'timezone' => 'America/Sao_Paulo', 'input_formatting' => 'talvez'])
        ->assertSessionHasErrors('input_formatting');
});

it('tells the browser whether live typing formatting is on, per company', function () {
    $a = companyAdminFor();
    $b = companyAdminFor();
    $a->company->updateSettings(['input_formatting' => false]);

    $this->actingAs($a)->get(route('settings.company.edit'))->assertSee('data-input-formatting="0"', false);
    $this->actingAs($b)->get(route('settings.company.edit'))->assertSee('data-input-formatting="1"', false);
});
