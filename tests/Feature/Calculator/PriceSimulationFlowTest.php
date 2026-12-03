<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\PriceSimulation;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Tender;
use App\Models\TenderItem;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
| M4 — fluxo da calculadora: o servidor decide (plano 5.4).
*/

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->world = quoteWorldFor($this->company, 'Alfa');
    $this->quote = answeredQuoteFor($this->world);
    $this->admin = companyAdminFor($this->company);
});

it('shows the server result on the initial page, before any JavaScript', function () {
    $this->actingAs($this->admin)->get(route('price-simulations.index', ['quote' => $this->quote->uuid]))
        ->assertOk()
        ->assertSee('value="11,20"', false)
        ->assertSee('value="320,00"', false)
        ->assertSee('value="12"', false)
        ->assertSee('value="400"', false)
        ->assertSee('Tributo destacado pelo fornecedor');
});

it('stores the prototype case with the server-calculated results and ignores client results', function () {
    $this->actingAs($this->admin)->post(route('price-simulations.store'), simulationPayload([
        'final_price' => '0,01', 'net_margin' => '999', 'worth_it' => '0', 'calculation_version' => 9, 'company_id' => 999, 'product_id' => 999, 'created_by' => 999,
    ]))->assertRedirect();

    $s = PriceSimulation::query()->firstOrFail();
    expect((string) $s->final_price)->toBe('15.69')
        ->and((string) $s->net_margin)->toBe('4.38')
        ->and($s->worth_it)->toBeTrue()
        ->and($s->calculation_version)->toBe(2)
        ->and($s->company_id)->toBe($this->company->id)
        ->and($s->product_id)->toBeNull()
        ->and($s->created_by)->toBe($this->admin->id)
        ->and((string) $s->cost)->toBe('11.20')->and((string) $s->tax_pct)->toBe('8.50')->and((string) $s->quantity)->toBe('400.000');

    $this->actingAs($this->admin)->get(route('price-simulations.show', $s))
        ->assertOk()->assertSee('R$ 15,69')->assertSee('R$ 4,38')->assertSee('24,47%')->assertSee('Compensa');
});

it('previews with the same numbers without saving or auditing', function () {
    $before = AuditLog::query()->count();

    $this->actingAs($this->admin)->post(route('price-simulations.preview'), simulationPayload())
        ->assertOk()->assertSee('R$ 15,69')->assertSee('R$ 6.276,00')->assertSee('R$ 1.752,00')->assertSee('24,47%')->assertSee('Compensa')
        ->assertSee('(R$ 11,20 × 400 + R$ 320,00) ÷ (400 × (100% − 8,5% − 15%)) = R$ 15,69')
        ->assertSee('R$ 7.160,00 − R$ 4.800,00 − R$ 608,00 = R$ 1.752,00 · 24,47%')
        ->assertSee('24,47% ≥ 15,00% → Compensa')
        ->assertSee('arredondado para cima');

    expect(PriceSimulation::query()->count())->toBe(0)->and(AuditLog::query()->count())->toBe($before);
});

it('rounds the final price UP (P3): 1,00 / 17% / 15% gives 1,48 and worth it at that reference', function () {
    $this->actingAs($this->admin)->post(route('price-simulations.preview'), simulationPayload(['cost' => '1', 'freight' => '0', 'tax_pct' => '17', 'margin_pct' => '15', 'reference_price' => '1,48', 'quantity' => '1']))
        ->assertOk()->assertSee('R$ 1,48')->assertSee('R$ 0,23')->assertSee('15,54%')->assertSee('Compensa');
});

it('validates every field and keeps old input', function (array $override, string $field, ?string $message = null) {
    $response = $this->actingAs($this->admin)->from(route('price-simulations.index'))->post(route('price-simulations.store'), simulationPayload($override));

    $response->assertRedirect(route('price-simulations.index'))->assertSessionHasErrors($field);

    if ($message !== null) {
        expect(session('errors')->first($field))->toBe($message);
    }

    expect(PriceSimulation::query()->count())->toBe(0);
})->with([
    'cost zero' => [['cost' => '0'], 'cost'],
    'cost with 3 decimals' => [['cost' => '11,205'], 'cost'],
    'tax with 3 decimals' => [['tax_pct' => '8,555'], 'tax_pct'],
    'quantity with 4 decimals' => [['quantity' => '1,0005'], 'quantity'],
    'freight negative' => [['freight' => '-1'], 'freight'],
    'reference zero' => [['reference_price' => '0'], 'reference_price'],
    'cost over the limit' => [['cost' => '100000000'], 'cost'],
    'sum equal to 100%' => [['tax_pct' => '50', 'margin_pct' => '50'], 'margin_pct', 'Tributo + margem precisam somar menos de 100%.'],
    'sum equal to 100% in integers' => [['tax_pct' => '49,99', 'margin_pct' => '50,01'], 'margin_pct', 'Tributo + margem precisam somar menos de 100%.'],
    'sum over 100%' => [['tax_pct' => '60', 'margin_pct' => '50'], 'margin_pct'],
    'final over the limit' => [['cost' => '99999999,99', 'freight' => '99999999,99', 'tax_pct' => '50', 'margin_pct' => '49,99', 'reference_price' => ''], 'margin_pct', 'O valor final passa do limite. Revise tributo e margem.'],
    'title too long' => [['title' => str_repeat('a', 121)], 'title'],
    'missing cost' => [['cost' => ''], 'cost'],
]);

it('accepts the limit sum 49,99 + 50 and stores no reference as no verdict', function () {
    $this->actingAs($this->admin)->post(route('price-simulations.store'), simulationPayload(['cost' => '1', 'freight' => '0', 'tax_pct' => '49,99', 'margin_pct' => '50', 'reference_price' => '', 'quantity' => '1']))->assertRedirect();

    $s = PriceSimulation::query()->firstOrFail();
    expect((string) $s->final_price)->toBe('10000.00')->and($s->net_margin)->toBeNull()->and($s->worth_it)->toBeNull();
});

it('prefills from a quote: total freight, tax hint, item reference and quantity', function () {
    $this->world['item']->forceFill(['reference_price' => '17.90'])->save();

    $this->actingAs($this->admin)->get(route('price-simulations.index', ['quote' => $this->quote->uuid]))
        ->assertOk()->assertSee('value="17,90"', false)->assertSee('PE Alfa/2026')
        ->assertSee('name="quote" value="'.$this->quote->uuid.'"', false)->assertSee('name="tender_item" value="'.$this->world['item']->uuid.'"', false);
});

it('copies the quote total freight without dividing, shows zero as included and a missing freight as a warning', function () {
    $this->quote->forceFill(['freight' => '100.00', 'reference_quantity' => '3.000'])->save();
    $this->actingAs($this->admin)->get(route('price-simulations.index', ['quote' => $this->quote->uuid, 'tender_item' => null]))->assertSee('value="100,00"', false)->assertDontSee('value="33,33"', false);

    $this->quote->forceFill(['freight' => '0.00'])->save();
    $this->actingAs($this->admin)->get(route('price-simulations.index', ['quote' => $this->quote->uuid]))->assertSee('value="0,00"', false)->assertSee('Incluso');

    $this->quote->forceFill(['freight' => null])->save();
    $this->actingAs($this->admin)->get(route('price-simulations.index', ['quote' => $this->quote->uuid]))->assertSee('O orçamento não informou frete.');
});

it('ignores a quote that is still awaiting, with a notice', function () {
    $awaiting = Quote::factory()->forSupplier($this->world['supplier'], $this->world['contact'])->forTenderItem($this->world['item'])->create();

    $this->actingAs($this->admin)->get(route('price-simulations.index', ['quote' => $awaiting->uuid]))
        ->assertOk()->assertSee('O orçamento ainda não foi respondido.')->assertDontSee('value="11,20"', false);
});

it('prefills from a tender item: reference, quantity and product; no reference leaves it empty', function () {
    $item = $this->world['item'];
    $this->actingAs($this->admin)->get(route('price-simulations.index', ['tender_item' => $item->uuid]))->assertOk()->assertSee('value="400"', false)->assertDontSee('value="17,90"', false);

    $item->forceFill(['reference_price' => '17.90'])->save();
    $this->actingAs($this->admin)->get(route('price-simulations.index', ['tender_item' => $item->uuid]))->assertSee('value="17,90"', false);
});

it('fixes the origin on create, keeps it on "save as new" and ignores a new origin on update', function () {
    $item = $this->world['item'];
    $otherItem = TenderItem::factory()->forTender($this->world['tender'])->create(['number' => 2, 'product_id' => $this->world['product']->id]);

    $this->actingAs($this->admin)->post(route('price-simulations.store'), simulationPayload(['quote' => $this->quote->uuid, 'tender_item' => $item->uuid]))->assertRedirect();
    $s = PriceSimulation::query()->firstOrFail();
    expect($s->quote_id)->toBe($this->quote->id)->and($s->tender_item_id)->toBe($item->id)->and($s->product_id)->toBe($this->world['product']->id);

    $this->actingAs($this->admin)->put(route('price-simulations.update', $s), simulationPayload(['cost' => '12', 'quote' => null, 'tender_item' => $otherItem->uuid]))->assertRedirect();
    $s->refresh();
    expect((string) $s->cost)->toBe('12.00')->and($s->quote_id)->toBe($this->quote->id)->and($s->tender_item_id)->toBe($item->id)
        ->and((string) $s->final_price)->toBe('16.74');

    $this->actingAs($this->admin)->post(route('price-simulations.store'), simulationPayload(['quote' => $this->quote->uuid, 'tender_item' => $item->uuid]))->assertRedirect();
    expect(PriceSimulation::query()->count())->toBe(2);
});

it('rejects an awaiting quote and a quote and item of different products on save', function () {
    $awaiting = Quote::factory()->forSupplier($this->world['supplier'], $this->world['contact'])->forTenderItem($this->world['item'])->create();
    $this->actingAs($this->admin)->post(route('price-simulations.store'), simulationPayload(['quote' => $awaiting->uuid]))->assertSessionHasErrors('quote');

    $otherProduct = Product::factory()->create(['company_id' => $this->company->id]);
    $otherItem = TenderItem::factory()->forTender($this->world['tender'])->create(['number' => 9, 'product_id' => $otherProduct->id]);
    $this->actingAs($this->admin)->post(route('price-simulations.store'), simulationPayload(['quote' => $this->quote->uuid, 'tender_item' => $otherItem->uuid]))->assertSessionHasErrors('quote');

    expect(PriceSimulation::query()->count())->toBe(0);
});

it('keeps the snapshot when the quote answer is corrected later and audits create, update and delete', function () {
    $this->actingAs($this->admin)->post(route('price-simulations.store'), simulationPayload(['quote' => $this->quote->uuid]))->assertRedirect();
    $s = PriceSimulation::query()->firstOrFail();

    $this->quote->forceFill(['price' => '99.00'])->save();
    expect((string) $s->fresh()->cost)->toBe('11.20')->and((string) $s->fresh()->final_price)->toBe('15.69');

    $this->actingAs($this->admin)->put(route('price-simulations.update', $s), simulationPayload(['margin_pct' => '20']))->assertRedirect();

    $updated = AuditLog::query()->where('action', 'price_simulations.updated')->firstOrFail();
    expect($updated->company_id)->toBe($this->company->id)
        ->and($updated->meta['changes']['margin_pct'])->toBe(['15.00', '20.00'])
        ->and(AuditLog::query()->where('action', 'price_simulations.created')->count())->toBe(1);

    $this->actingAs($this->admin)->delete(route('price-simulations.destroy', $s))->assertRedirect(route('price-simulations.saved'));
    expect(PriceSimulation::query()->count())->toBe(0)->and(AuditLog::query()->where('action', 'price_simulations.deleted')->count())->toBe(1);
});

it('lists, filters and searches the saved simulations', function () {
    $item = $this->world['item'];
    $worth = PriceSimulation::factory()->fromQuote($this->quote)->forTenderItem($item)->withReference('17.90')->create(['title' => 'Detergente Alfa']);
    $not = PriceSimulation::factory()->standalone()->create(['company_id' => $this->company->id, 'margin_pct' => '60.00', 'title' => 'Avulsa ruim']);
    $none = PriceSimulation::factory()->standalone()->withoutReference()->create(['company_id' => $this->company->id, 'title' => 'Sem referência']);
    $old = PriceSimulation::factory()->standalone()->create(['company_id' => $this->company->id, 'title' => 'Muito antiga', 'created_at' => now()->subDays(120)]);

    $get = fn (array $query = []) => $this->actingAs($this->admin)->get(route('price-simulations.saved', $query));

    $get()->assertOk()->assertSeeInOrder(['Sem referência', 'Avulsa ruim', 'Detergente Alfa'])->assertSee('Muito antiga');
    $get(['verdict' => 'worth_it'])->assertSee('Detergente Alfa')->assertDontSee('Avulsa ruim')->assertDontSee('Sem referência');
    $get(['verdict' => 'not_worth_it'])->assertSee('Avulsa ruim')->assertDontSee('Detergente Alfa');
    $get(['verdict' => 'no_reference'])->assertSee('Sem referência')->assertDontSee('Detergente Alfa');
    $get(['origin' => 'quote'])->assertSee('Detergente Alfa')->assertDontSee('Sem referência');
    $get(['origin' => 'standalone'])->assertSee('Sem referência')->assertDontSee('Detergente Alfa');
    $get(['tender' => $this->world['tender']->uuid])->assertSee('Detergente Alfa')->assertDontSee('Avulsa ruim');
    $get(['period' => '30'])->assertDontSee('Muito antiga')->assertSee('Detergente Alfa');
    $get(['q' => $this->quote->code()])->assertSee('Detergente Alfa')->assertDontSee('Avulsa ruim');
    $get(['q' => (string) $this->quote->number])->assertSee('Detergente Alfa');
    $get(['q' => 'ruim'])->assertSee('Avulsa ruim')->assertDontSee('Sem referência');
    $get(['page' => 1, 'q' => 'zzz'])->assertSee('Nenhuma simulação encontrada');
    $get(['tender' => (string) Str::uuid()])->assertOk();
});

it('exports the CSV with BOM, semicolons, decimal commas, neutralized formulas and an audit row', function () {
    PriceSimulation::factory()->fromQuote($this->quote)->forTenderItem($this->world['item'])->withReference('17.90')->create(['title' => '=HYPERLINK("x")']);

    $response = $this->actingAs($this->admin)->get(route('price-simulations.export'))->assertOk();
    $csv = $response->streamedContent();

    expect(str_starts_with($csv, "\xEF\xBB\xBF"))->toBeTrue()
        ->and($csv)->toContain('Simulação;Origem;Orçamento;Fornecedor;Edital;Item;Produto;Quantidade;"Custo unitário";"Frete total"')
        ->and($csv)->toContain('"Margem líquida unitária";"Margem líquida (%)";"Margem líquida total";Veredito')
        ->and($csv)->toContain("'=HYPERLINK")
        ->and($csv)->toContain(';11,20;320,00;12,00;15,00;16,44;6576,00;17,90;3,75;20,95;1500,00;Compensa;');

    $log = AuditLog::query()->where('action', 'price_simulations.exported')->firstOrFail();
    expect($log->meta['rows'])->toBe(1)->and($log->meta['with_margins'])->toBeTrue();
});

it('blocks deleting a quote, product, tender item and tender that have simulations, and the FKs restrict', function () {
    $item = $this->world['item'];
    PriceSimulation::factory()->fromQuote($this->quote)->forTenderItem($item)->create();

    $this->actingAs($this->admin);

    $this->delete(route('quotes.destroy', $this->quote))->assertRedirect()->assertSessionHas('error');
    expect(Quote::query()->count())->toBeGreaterThan(0)->and(Quote::query()->whereKey($this->quote->id)->exists())->toBeTrue();
    expect(AuditLog::query()->where('action', 'quotes.delete_blocked')->count())->toBe(1);

    expect($this->quote->fresh()->deletionBlockers())->toContain('Usado em 1 simulação.');
    expect($this->world['product']->deletionBlockers())->toContain('Usado em 1 simulação.');
    expect($this->world['tender']->deletionBlockers())->toContain('1 item tem simulações salvas.');

    $this->delete(route('products.destroy', $this->world['product']))->assertRedirect()->assertSessionHas('error');
    $this->delete(route('tenders.destroy', $this->world['tender']))->assertRedirect()->assertSessionHas('error');
    expect(Product::query()->whereKey($this->world['product']->id)->exists())->toBeTrue()->and(Tender::query()->whereKey($this->world['tender']->id)->exists())->toBeTrue();

    // FK restrict: nem o banco deixa apagar.
    expect(fn () => DB::table('tender_items')->where('id', $item->id)->delete())->toThrow(QueryException::class);
    expect(fn () => DB::table('quotes')->where('id', $this->quote->id)->delete())->toThrow(QueryException::class);
});

it('keeps a tender item with simulations: no removal or product change, but quantity and reference price can change', function () {
    $item = $this->world['item'];
    PriceSimulation::factory()->forTenderItem($item)->create();
    $other = Product::factory()->create(['company_id' => $this->company->id]);

    $row = fn (array $over = []) => array_merge(['uuid' => $item->uuid, 'number' => 1, 'product' => $this->world['product']->uuid, 'quantity' => '400', 'unit' => 'Galão', 'reference_price' => ''], $over);
    $put = fn (array $items) => $this->actingAs($this->admin)->put(route('tenders.update', $this->world['tender']), tenderPayload($this->world['publicBody'], $items, ['number' => $this->world['tender']->number, 'session_date' => $this->world['tender']->session_at->setTimezone($this->company->timezone())->format('Y-m-d'), 'session_time' => $this->world['tender']->session_at->setTimezone($this->company->timezone())->format('H:i'), 'confirm_past_session' => '1']));

    $put([$row(['product' => $other->uuid])])->assertSessionHasErrors('items.0.product');
    expect($item->fresh()->product_id)->toBe($this->world['product']->id);

    $new = ['number' => 2, 'product' => $this->world['product']->uuid, 'quantity' => '5', 'unit' => 'Galão'];
    $put([$new])->assertSessionHasErrors('items');
    expect(TenderItem::query()->whereKey($item->id)->exists())->toBeTrue();

    $put([$row(['quantity' => '450', 'reference_price' => '17,90'])])->assertSessionHasNoErrors();
    expect((string) $item->fresh()->reference_price)->toBe('17.90')->and((string) $item->fresh()->quantity)->toBe('450.000');
});

it('edits the reference price in the tender item form and keeps it when the field is absent', function () {
    $item = $this->world['item'];
    $this->actingAs($this->admin)->get(route('tenders.edit', $this->world['tender']))->assertOk()->assertSee('Valor de referência');
    $item->forceFill(['reference_price' => '17.90'])->save();
    $this->get(route('tenders.edit', $this->world['tender']))->assertSee('value="17,90"', false);
    $this->get(route('tenders.show', $this->world['tender']))->assertSee('Ref. R$ 17,90')->assertSee('Simular');
});

it('exports a negative net margin as a plain number, without the formula apostrophe (REV4-01)', function () {
    PriceSimulation::factory()->standalone()->create(['company_id' => $this->company->id, 'title' => '-titulo', 'cost' => '10.00', 'freight' => '0.00', 'reference_price' => '5.00']);

    $csv = $this->actingAs($this->admin)->get(route('price-simulations.export'))->assertOk()->streamedContent();

    expect($csv)->toMatch('/;-\d+,\d{2};/')
        ->and($csv)->not->toMatch("/'-\d+,\d{2}/")
        ->and($csv)->toContain("'-titulo");
});

it('ignores a field forged as an array when the form comes back after validation (REV4-02)', function () {
    $this->actingAs($this->admin)->from(route('price-simulations.index'))
        ->post(route('price-simulations.store'), simulationPayload(['cost' => ['x']]))
        ->assertSessionHasErrors('cost');

    $this->actingAs($this->admin)->get(route('price-simulations.index'))->assertOk();
});

it('exports simulation numbers in one format, without thousands separators (REV7-04)', function () {
    config(['ehda.rate_limits.exports_per_minute' => 100]);
    PriceSimulation::factory()->standalone()->create(['company_id' => $this->company->id, 'cost' => '1234.56', 'freight' => '1.00', 'quantity' => '1500.000', 'reference_price' => '9999.99']);

    $csv = $this->actingAs($this->admin)->get(route('price-simulations.export'))->assertOk()->streamedContent();

    expect($csv)->toContain('1234,56')->toContain('9999,99')->not->toContain('1.234,56')->not->toContain('9.999,99')->not->toContain('1.500');
});

it('warns when the item quantity differs from the quoted quantity, since the freight is a total (REV10-07)', function () {
    $this->world['item']->forceFill(['quantity' => '800.000'])->save();

    $this->actingAs($this->admin)->get(route('price-simulations.index', ['quote' => $this->quote->uuid, 'tender_item' => $this->world['item']->uuid]))
        ->assertOk()->assertSee('O frete do orçamento vale para 400 un e o item tem 800 un')->assertSee('value="320,00"', false);
});

it('does not warn when the quantities match (REV10-07)', function () {
    $this->actingAs($this->admin)->get(route('price-simulations.index', ['quote' => $this->quote->uuid]))
        ->assertOk()->assertDontSee('O frete do orçamento vale para');
});

it('exports and lists a saved simulation whose total freight is above the input limit without a 500 (REV10-02)', function () {
    config(['ehda.rate_limits.exports_per_minute' => 100]);
    $big = PriceSimulation::factory()->standalone()->create(['company_id' => $this->company->id, 'title' => 'Frete enorme', 'cost' => '10.00', 'freight' => '500000000.00', 'quantity' => '1.000', 'reference_price' => '20.00', 'final_price' => '500000010.00', 'net_margin' => null, 'worth_it' => null]);
    PriceSimulation::factory()->standalone()->create(['company_id' => $this->company->id, 'title' => 'Normal', 'cost' => '10.00', 'freight' => '5.00', 'quantity' => '1.000']);

    expect($big->tryResult())->toBeNull();

    $csv = $this->actingAs($this->admin)->get(route('price-simulations.export'))->assertOk()->streamedContent();
    expect($csv)->toContain('Frete enorme')->toContain('500000000,00')->toContain('Normal');

    $this->actingAs($this->admin)->get(route('price-simulations.index'))->assertOk()->assertSee('Frete enorme');
});
