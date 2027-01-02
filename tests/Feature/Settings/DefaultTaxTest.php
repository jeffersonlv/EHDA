<?php

use App\Models\AuditLog;
use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Company;
use App\Models\PriceSimulation;

/*
| Tributo padrão da empresa (ADR-0013, plano M6 P8). Sugestão no campo de tributo da compra
| quando o item não tem simulação. A simulação continua tendo prioridade.
*/

it('saves the default tax in the own company with pt-BR decimals and audits it', function () {
    $a = companyAdminFor();

    $this->actingAs($a)->put(route('settings.company.update'), [
        'document_alert_days' => 30,
        'timezone' => 'America/Sao_Paulo',
        'default_tax_pct' => '8,5',
    ])->assertSessionHasNoErrors();

    $a->company->refresh();
    $log = AuditLog::where('action', 'company.settings_updated')->latest('id')->firstOrFail();

    expect($a->company->defaultTaxPct())->toBe('8.50')
        ->and($log->meta['after']['default_tax_pct'])->toBe('8.50')
        ->and($log->meta['before']['default_tax_pct'])->toBeNull();
});

it('clears the default tax when the field is left empty', function () {
    $a = companyAdminFor();
    $a->company->updateSettings(['default_tax_pct' => '6.00']);

    $this->actingAs($a)->put(route('settings.company.update'), [
        'document_alert_days' => 30,
        'timezone' => 'America/Sao_Paulo',
        'default_tax_pct' => '',
    ])->assertSessionHasNoErrors();

    expect($a->company->fresh()->defaultTaxPct())->toBeNull();
});

it('rejects an invalid default tax and keeps the saved value', function (string $value) {
    $a = companyAdminFor();
    $a->company->updateSettings(['default_tax_pct' => '6.00']);

    $this->actingAs($a)->put(route('settings.company.update'), [
        'document_alert_days' => 30,
        'timezone' => 'America/Sao_Paulo',
        'default_tax_pct' => $value,
    ])->assertSessionHasErrors('default_tax_pct');

    expect($a->company->fresh()->defaultTaxPct())->toBe('6.00');
})->with([
    'above 99.99' => ['100'],
    'negative' => ['-1'],
    'not a number' => ['abc'],
]);

it('refuses to store an invalid default tax through the model', function () {
    $a = companyAdminFor();

    expect(fn () => $a->company->updateSettings(['default_tax_pct' => 150]))->toThrow(InvalidArgumentException::class);
    expect($a->company->fresh()->defaultTaxPct())->toBeNull();
});

it('suggests the company default tax on the purchase only when there is no simulation', function () {
    $company = Company::factory()->create();
    $company->updateSettings(['default_tax_pct' => '7.25']);
    $w = postSaleWorldFor($company);
    $note = CommitmentNote::factory()->forTender($w['tender'])->create(['number' => '2026NE000900']);
    $withoutSim = CommitmentNoteItem::factory()->forNote($note)->create(['tender_item_id' => $w['won2']->id, 'quantity' => '10.000', 'unit_price' => '5.00']);
    $withSim = CommitmentNoteItem::factory()->forNote($note)->create(['tender_item_id' => $w['won1']->id, 'quantity' => '10.000', 'unit_price' => '5.00']);
    PriceSimulation::factory()->standalone()->create(['company_id' => $company->id, 'tender_item_id' => $w['won1']->id, 'tax_pct' => '9.00']);
    $admin = companyAdminFor($company);

    $html = $this->actingAs($admin)->get(route('tenders.purchases.create', [$w['tender'], $withoutSim]))->assertOk()->getContent();
    expect($html)->toContain('name="estimated_tax_pct" type="text" value="7,25"');

    $html = $this->actingAs($admin)->get(route('tenders.purchases.create', [$w['tender'], $withSim]))->assertOk()->getContent();
    expect($html)->toContain('name="estimated_tax_pct" type="text" value="9')
        ->and($html)->not->toContain('value="7,25"');
});

it('never applies the default tax of another company', function () {
    $a = Company::factory()->create();
    $b = Company::factory()->create();
    $b->updateSettings(['default_tax_pct' => '12.00']);
    $w = postSaleWorldFor($a);
    $note = CommitmentNote::factory()->forTender($w['tender'])->create(['number' => '2026NE000901']);
    $line = CommitmentNoteItem::factory()->forNote($note)->create(['tender_item_id' => $w['won2']->id, 'quantity' => '10.000', 'unit_price' => '5.00']);
    $adminA = companyAdminFor($a);

    $html = $this->actingAs($adminA)->get(route('tenders.purchases.create', [$w['tender'], $line]))->assertOk()->getContent();

    expect($html)->toContain('name="estimated_tax_pct" type="text" value=""')
        ->and($html)->not->toContain('value="12,00"');
});
