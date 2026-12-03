<?php

use App\Models\AuditLog;
use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Supplier;
use App\Support\PostSale\PostSaleProgress;
use Database\Factories\InvoiceFactory;
use Database\Factories\PurchaseFactory;

/*
| A03a — nota fiscal por empenho e margem tributada (plano M5 2.4/2.7/2.8). Mundo: PE 112 do protótipo
| (Luva 600 × 46,00 e Álcool 1.200 × 17,50; compras 29,50/850 e 11,25/600; tributo estimado 8,5%).
*/

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->w = postSaleWorldFor($this->company);
    $this->tender = $this->w['tender'];
    $this->admin = companyAdminFor($this->company);
    $this->note = CommitmentNote::factory()->forTender($this->tender)->create(['number' => '2026NE000873']);
    $this->line1 = CommitmentNoteItem::factory()->forNote($this->note)->create(['tender_item_id' => $this->w['won1']->id, 'quantity' => '600.000', 'unit_price' => '46.00']);
    $this->line2 = CommitmentNoteItem::factory()->forNote($this->note)->create(['tender_item_id' => $this->w['won2']->id, 'quantity' => '1200.000', 'unit_price' => '17.50']);
    CommitmentNote::withoutGlobalScopes()->whereKey($this->note->id)->update(['amount' => '48600.00']);
    $supplier = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Brilho Sul']);
    PurchaseFactory::new()->forItem($this->line1)->forSupplier($supplier)->create(['unit_cost' => '29.50', 'freight' => '850.00', 'estimated_tax_pct' => '8.50']);
    PurchaseFactory::new()->forItem($this->line2)->forSupplier($supplier)->create(['unit_cost' => '11.25', 'freight' => '600.00', 'estimated_tax_pct' => '8.50']);
});

function invoiceBody($test, array $overrides = []): array
{
    return array_merge([
        'number' => 'NF-e 004512', 'issued_at' => '2026-10-20', 'amount' => '48.600,00',
        'items' => [
            ['commitment_note_item' => $test->line1->uuid, 'tax_pct' => '9,25'],
            ['commitment_note_item' => $test->line2->uuid, 'tax_pct' => '9,25'],
        ],
    ], $overrides);
}

function storeInvoice($test, array $body, $as = null)
{
    return $test->actingAs($as ?? $test->admin)->post(route('tenders.invoices.store', [$test->tender, $test->note]), $body);
}

it('registers one invoice per commitment note with server-set item amounts, audits it and warns when the value differs', function () {
    storeInvoice($this, invoiceBody($this, ['company_id' => 999, 'commitment_note_id' => 999, 'items' => [
        ['commitment_note_item' => $this->line1->uuid, 'tax_pct' => '9,25', 'amount' => '1,00'],
        ['commitment_note_item' => $this->line2->uuid, 'tax_pct' => '9,25'],
    ]]))->assertRedirect(route('tenders.post-sale.show', $this->tender))->assertSessionHas('status')->assertSessionMissing('warning')->assertSessionHasNoErrors();

    $invoice = Invoice::withoutGlobalScopes()->firstOrFail();
    $items = InvoiceItem::withoutGlobalScopes()->orderBy('id')->get();

    expect($invoice->company_id)->toBe($this->company->id)->and($invoice->commitment_note_id)->toBe($this->note->id)
        ->and((string) $invoice->amount)->toBe('48600.00')->and($invoice->created_by)->toBe($this->admin->id)
        ->and($items->pluck('amount')->map(fn ($a) => (string) $a)->all())->toBe(['27600.00', '21000.00'])
        ->and($items->pluck('tax_pct')->map(fn ($a) => (string) $a)->all())->toBe(['9.25', '9.25'])
        ->and(AuditLog::where('action', 'invoices.created')->count())->toBe(1)
        ->and(AuditLog::where('action', 'invoices.items_synced')->count())->toBe(1);

    // Uma por empenho: abrir o formulário de novo leva à edição; gravar de novo edita (sem segunda NF).
    $this->actingAs($this->admin)->get(route('tenders.invoices.create', [$this->tender, $this->note]))->assertRedirect(route('tenders.invoices.edit', [$this->tender, $this->note]));
    storeInvoice($this, invoiceBody($this, ['number' => 'NF-e 9', 'amount' => '48.000,00']))->assertSessionHas('warning');
    expect(Invoice::withoutGlobalScopes()->count())->toBe(1)->and(Invoice::withoutGlobalScopes()->first()->number)->toBe('NF-e 9')
        ->and(InvoiceItem::withoutGlobalScopes()->count())->toBe(2);
});

it('accepts a blank real tax and keeps the invoice step in progress until every item has one', function () {
    storeInvoice($this, invoiceBody($this, ['items' => [
        ['commitment_note_item' => $this->line1->uuid, 'tax_pct' => ''],
        ['commitment_note_item' => $this->line2->uuid, 'tax_pct' => '9,25'],
    ]]))->assertSessionHasNoErrors();

    expect(InvoiceItem::withoutGlobalScopes()->orderBy('id')->pluck('tax_pct')->map(fn ($t) => $t === null ? null : (string) $t)->all())->toBe([null, '9.25']);

    $page = $this->actingAs($this->admin)->get(route('tenders.post-sale.show', $this->tender))->assertOk();
    $page->assertSee('a informar')->assertSee('1 de 2 itens');

    $values = fn (array $s) => array_map(fn ($x) => $x->value, $s);
    expect($values(PostSaleProgress::steps(2, 2, 1, 2, 2, 2, 1, 2, 1))['invoice'])->toBe('in_progress');
});

it('shows the prototype taxed margin, the estimated versus real difference and the effective tax', function () {
    storeInvoice($this, invoiceBody($this));

    $page = $this->actingAs($this->admin)->get(route('tenders.post-sale.show', $this->tender))->assertOk();
    $page->assertSee('3. Nota fiscal')->assertSee('4. Margem por item e consolidada')
        ->assertSee('R$ 6.497,00 · 23,54%', false)->assertSee('R$ 4.957,50 · 23,61%', false)
        ->assertSee('R$ 11.454,50 · 23,57%', false)->assertSee('R$ 4.495,50', false)
        ->assertSee('−R$ 364,50 · −0,75 p.p.', false)->assertSee('Tributo efetivo real: 9,25%')
        ->assertSee('Diferença de −R$ 364,50 no consolidado (−0,75 p.p.): tributo real de 9,25% contra 8,50% das simulações salvas.', false);
    expect(substr_count($page->getContent(), '2 de 2 itens'))->toBeGreaterThanOrEqual(4);

    // O tributo real muda: a margem recalcula na leitura (nada derivado é gravado).
    $this->actingAs($this->admin)->put(route('tenders.invoices.update', [$this->tender, $this->note]), invoiceBody($this, ['items' => [
        ['commitment_note_item' => $this->line1->uuid, 'tax_pct' => '5'], ['commitment_note_item' => $this->line2->uuid, 'tax_pct' => '5'],
    ]]))->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->get(route('tenders.post-sale.show', $this->tender))->assertSee('R$ 13.520,00', false)->assertSee('Diferença de R$ 1.701,00', false);
    expect(array_keys(InvoiceItem::withoutGlobalScopes()->first()->getAttributes()))->not->toContain('taxed_margin');
});

it('leaves out of the taxed totals the items without purchase or real tax and shows a dash', function () {
    storeInvoice($this, invoiceBody($this, ['items' => [
        ['commitment_note_item' => $this->line1->uuid, 'tax_pct' => '9,25'], ['commitment_note_item' => $this->line2->uuid, 'tax_pct' => ''],
    ]]));

    $page = $this->actingAs($this->admin)->get(route('tenders.post-sale.show', $this->tender))->assertOk();
    $page->assertSee('1 de 2 itens')->assertSee('R$ 6.497,00 · 23,54%', false)->assertSee('−R$ 207,00 · −0,75 p.p.', false);
});

it('lets an operator without Margens register the invoice without touching the real tax, which stays hidden and preserved', function () {
    InvoiceFactory::new()->forNote($this->note)->withTax('9.25')->create(['number' => 'NF-ORIG']);
    $operator = memberFor($this->company, 'operator');

    $page = $this->actingAs($operator)->get(route('tenders.post-sale.show', $this->tender))->assertOk();
    $html = $page->getContent();
    $page->assertSee('NF-ORIG')->assertSee('R$ 27.600,00', false)->assertSee('Editar nota fiscal');

    foreach (['9,25', 'Margem tributada', 'Diferença de', 'Tributo real', '6.497,00', '11.454,50'] as $secret) {
        expect($html)->not->toContain($secret);
    }

    $form = $this->actingAs($operator)->get(route('tenders.invoices.edit', [$this->tender, $this->note]))->assertOk()->getContent();
    expect($form)->not->toContain('tax_pct')->and($form)->not->toContain('9,25');

    // Corpo forjado com "items": o tributo gravado é preservado.
    $this->actingAs($operator)->put(route('tenders.invoices.update', [$this->tender, $this->note]), invoiceBody($this, ['number' => 'NF-NOVA', 'items' => [
        ['commitment_note_item' => $this->line1->uuid, 'tax_pct' => '1'], ['commitment_note_item' => $this->line2->uuid, 'tax_pct' => '1'],
    ]]))->assertSessionHasNoErrors();
    $this->actingAs($operator)->put(route('tenders.invoices.update', [$this->tender, $this->note]).'?items[0][tax_pct]=2', invoiceBody($this, ['number' => 'NF-NOVA']))->assertSessionHasNoErrors();

    expect(Invoice::withoutGlobalScopes()->first()->number)->toBe('NF-NOVA')
        ->and(InvoiceItem::withoutGlobalScopes()->pluck('tax_pct')->map(fn ($t) => (string) $t)->unique()->all())->toBe(['9.25']);

    // Sem tributo informado ainda, a NF nova do operador nasce com o tributo em branco (a informar).
    $this->actingAs($this->admin)->delete(route('tenders.invoices.destroy', [$this->tender, $this->note]))->assertRedirect();
    $this->actingAs($operator)->post(route('tenders.invoices.store', [$this->tender, $this->note]), ['number' => 'NF-2', 'issued_at' => '2026-10-21', 'amount' => '48600,00'])->assertSessionHasNoErrors();
    expect(InvoiceItem::withoutGlobalScopes()->whereNotNull('tax_pct')->count())->toBe(0)->and(InvoiceItem::withoutGlobalScopes()->count())->toBe(2);
});

it('denies the invoice routes without the post-sale action and answers 404 for a note outside the tender', function () {
    $viewer = userWithPermissions($this->company, ['tenders' => ['view'], 'post_sale' => ['view']]);
    $this->actingAs($viewer)->get(route('tenders.invoices.create', [$this->tender, $this->note]))->assertForbidden();
    $this->actingAs($viewer)->post(route('tenders.invoices.store', [$this->tender, $this->note]), invoiceBody($this))->assertForbidden();

    $other = postSaleWorldFor($this->company, 'Outro');
    $this->actingAs($this->admin)->get(route('tenders.invoices.create', [$other['tender'], $this->note]))->assertNotFound();
    expect(Invoice::withoutGlobalScopes()->count())->toBe(0);
});

it('validates number, date, value, real tax and the items against the note', function () {
    foreach ([
        ['number' => ''], ['number' => str_repeat('N', 41)], ['issued_at' => '2026-13-40'], ['amount' => '0'], ['amount' => '10,005'], ['amount' => '1.000.000.000.000,00'],
        ['items' => [['commitment_note_item' => $this->line1->uuid, 'tax_pct' => '100']]],
        ['items' => [['commitment_note_item' => $this->line1->uuid, 'tax_pct' => '9,255']]],
        ['items' => [['commitment_note_item' => $this->line1->uuid, 'tax_pct' => '-1']]],
        ['items' => [['commitment_note_item' => 'not-a-uuid', 'tax_pct' => '1']]],
        ['items' => [['commitment_note_item' => (string) fake()->uuid(), 'tax_pct' => '1']]],
        ['items' => 'x'],
    ] as $bad) {
        storeInvoice($this, invoiceBody($this, $bad))->assertSessionHasErrors();
    }

    expect(Invoice::withoutGlobalScopes()->count())->toBe(0);
});

it('locks the commitment note after the invoice and releases it when the invoice is deleted', function () {
    storeInvoice($this, invoiceBody($this));

    $noteBody = ['number' => '2026NE000873', 'issued_at' => '2026-10-02', 'items' => [
        ['tender_item' => $this->w['won1']->uuid, 'quantity' => '500', 'unit_price' => '46,00'],
        ['tender_item' => $this->w['won2']->uuid, 'quantity' => '1200', 'unit_price' => '17,50'],
    ]];
    $this->actingAs($this->admin)->get(route('tenders.commitment-notes.edit', [$this->tender, $this->note]))->assertRedirect(route('tenders.post-sale.show', $this->tender))->assertSessionHas('warning');
    $this->actingAs($this->admin)->put(route('tenders.commitment-notes.update', [$this->tender, $this->note]), $noteBody)->assertSessionHasErrors('number');
    expect((string) CommitmentNoteItem::withoutGlobalScopes()->find($this->line1->id)->quantity)->toBe('600.000');

    // Com compra e NF, a exclusão do empenho é bloqueada com os dois motivos.
    $this->actingAs($this->admin)->delete(route('tenders.commitment-notes.destroy', [$this->tender, $this->note]))->assertSessionHas('error');
    expect(CommitmentNote::withoutGlobalScopes()->count())->toBe(1);
    expect(AuditLog::where('action', 'commitment_notes.delete_blocked')->first()->meta['reasons'])->toContain('Há nota fiscal registrada neste empenho.');

    $this->actingAs($this->admin)->delete(route('tenders.invoices.destroy', [$this->tender, $this->note]))->assertRedirect(route('tenders.post-sale.show', $this->tender))->assertSessionHas('status');
    expect(Invoice::withoutGlobalScopes()->count())->toBe(0)->and(InvoiceItem::withoutGlobalScopes()->count())->toBe(0)
        ->and(AuditLog::where('action', 'invoices.deleted')->count())->toBe(1);
    $this->actingAs($this->admin)->put(route('tenders.commitment-notes.update', [$this->tender, $this->note]), $noteBody)->assertSessionHasNoErrors();
});

it('records the real tax values in the audit trail on every change', function () {
    storeInvoice($this, invoiceBody($this));
    $this->actingAs($this->admin)->put(route('tenders.invoices.update', [$this->tender, $this->note]), invoiceBody($this, ['items' => [
        ['commitment_note_item' => $this->line1->uuid, 'tax_pct' => '7,5'], ['commitment_note_item' => $this->line2->uuid, 'tax_pct' => '9,25'],
    ]]));

    $sync = AuditLog::where('action', 'invoices.items_synced')->latest('id')->first();
    expect($sync->meta['before'][0])->toBe(['item' => 1, 'amount' => '27600.00', 'tax_pct' => '9.25'])
        ->and($sync->meta['after'][0])->toBe(['item' => 1, 'amount' => '27600.00', 'tax_pct' => '7.50']);
});
