<?php

use App\Models\AuditLog;
use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Company;
use App\Models\Supplier;
use Database\Factories\InvoiceFactory;
use Database\Factories\PurchaseFactory;
use Illuminate\Support\Facades\Route;

/*
| A03a — CSV do pós-venda (plano M5 3.7, P14): uma linha por item de empenho, colunas financeiras só com Margens.
*/

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->w = postSaleWorldFor($this->company);
    $this->tender = $this->w['tender'];
    $this->admin = companyAdminFor($this->company);
    $this->note = CommitmentNote::factory()->forTender($this->tender)->create(['number' => '2026NE000873']);
    $this->line1 = CommitmentNoteItem::factory()->forNote($this->note)->create(['tender_item_id' => $this->w['won1']->id, 'quantity' => '600.000', 'unit_price' => '46.00']);
    CommitmentNote::withoutGlobalScopes()->whereKey($this->note->id)->update(['amount' => '27600.00']);
    $this->supplier = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => '=HYPERLINK("http://x")']);
    PurchaseFactory::new()->forItem($this->line1)->forSupplier($this->supplier)->create(['unit_cost' => '29.50', 'freight' => '850.00', 'estimated_tax_pct' => '8.50']);
    InvoiceFactory::new()->forNote($this->note)->withTax('9.25')->create(['number' => 'NF-e 004512']);
});

function exportCsv($test, $as = null)
{
    $response = $test->actingAs($as ?? $test->admin)->get(route('tenders.post-sale.export', $test->tender))->assertOk();
    $lines = array_map(fn ($l) => str_getcsv($l, ';', '"', ''), array_filter(explode("\n", str_replace("\r", '', $response->streamedContent()))));

    return [$response, $lines];
}

it('exports one row per commitment item with every financial column, comma decimals and neutralized formulas', function () {
    [$response, $lines] = exportCsv($this);
    $header = $lines[0];
    $header[0] = ltrim($header[0], "\xEF\xBB\xBF");
    $row = array_combine($header, $lines[1]);

    expect($response->headers->get('content-type'))->toContain('text/csv')
        ->and($response->streamedContent())->toStartWith("\xEF\xBB\xBF")
        ->and($row['Edital'])->toBe($this->tender->number)->and($row['Empenho'])->toBe('2026NE000873')->and($row['Total (venda)'])->toBe('27600,00')
        // O fornecedor começa com "=": ganha o apóstrofo; o número que o sistema formatou não.
        ->and($row['Fornecedor'])->toBe("'=HYPERLINK(\"http://x\")")
        ->and($row['Valor unitário de compra'])->toBe('29,50')->and($row['Frete total'])->toBe('850,00')->and($row['Custo'])->toBe('18550,00')
        ->and($row['Margem bruta'])->toBe('9050,00')->and($row['Margem bruta (%)'])->toBe('32,79')
        ->and($row['Margem calculada'])->toBe('6704,00')->and($row['NF'])->toBe('NF-e 004512')->and($row['Tributo real (%)'])->toBe('9,25')
        ->and($row['Margem tributada'])->toBe('6497,00')->and($row['Margem tributada (%)'])->toBe('23,54')
        ->and($row['Diferença real × estimada'])->toBe('-207,00')->and($row['Diferença (p.p.)'])->toBe('-0,75');

    // Item vencido sem empenho sai em branco nas colunas de empenho; o item perdido não entra.
    expect(count($lines))->toBe(3)->and(array_combine($header, $lines[2])['Empenho'])->toBe('')->and(array_combine($header, $lines[2])['Resultado'])->toBe('Venceu')
        ->and(array_combine($header, $lines[2])['Margem bruta'])->toBe('');

    $log = AuditLog::where('action', 'post_sale.exported')->firstOrFail();
    expect($log->meta['rows'])->toBe(2)->and($log->meta['with_financials'])->toBeTrue();
});

it('keeps purchase values, taxes and margins out of the file without Margens, but keeps the invoice number', function () {
    $operator = userWithPermissions($this->company, ['tenders' => ['view'], 'post_sale' => ['view', 'export'], 'suppliers' => ['view']]);
    [$response, $lines] = exportCsv($this, $operator);
    $text = $response->streamedContent();

    foreach (['29,50', '850,00', '18550,00', '9050,00', '32,79', '9,25', '6497,00', 'Margem', 'Tributo', 'Custo', 'Frete total', 'Diferença'] as $secret) {
        expect($text)->not->toContain($secret);
    }

    expect($text)->toContain('NF-e 004512')->and($text)->toContain('27600,00')->and($lines[0])->not->toContain('Orçamento');
    expect(AuditLog::where('action', 'post_sale.exported')->first()->meta['with_financials'])->toBeFalse();

    // "Ver" em Margens sem "Exportar": também sem as colunas (o CSV exige exportar valores financeiros).
    $viewOnly = userWithPermissions($this->company, ['tenders' => ['view'], 'post_sale' => ['view', 'export'], 'financials' => ['view']]);
    expect(exportCsv($this, $viewOnly)[0]->streamedContent())->not->toContain('9050,00')->and(exportCsv($this, $viewOnly)[0]->streamedContent())->not->toContain('Fornecedor');
});

it('requires the export action, throttles with the named exports limiter and is a GET with a policy', function () {
    $noExport = userWithPermissions($this->company, ['tenders' => ['view'], 'post_sale' => ['view']]);
    $this->actingAs($noExport)->get(route('tenders.post-sale.export', $this->tender))->assertForbidden();

    $route = Route::getRoutes()->getByName('tenders.post-sale.export');
    expect($route->gatherMiddleware())->toContain('throttle:exports')->and(collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'can:')))->toBeTrue();

    $page = $this->actingAs($this->admin)->get(route('tenders.post-sale.show', $this->tender))->assertOk();
    $page->assertSee(route('tenders.post-sale.export', $this->tender), false);
    $this->actingAs($noExport)->get(route('tenders.post-sale.show', $this->tender))->assertDontSee(route('tenders.post-sale.export', $this->tender), false);
});
