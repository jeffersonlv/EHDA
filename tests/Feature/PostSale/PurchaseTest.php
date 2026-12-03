<?php

use App\Models\AuditLog;
use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Company;
use App\Models\PriceSimulation;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Quote;
use App\Models\Supplier;
use App\Support\PostSale\PostSaleProgress;
use Database\Factories\PurchaseFactory;

/*
| M5b — compra por item de empenho (plano 2.7). Mundo: PE 112 do protótipo (Luva 600 × 46,00; Álcool 1.200 × 17,50).
*/

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->w = postSaleWorldFor($this->company);
    $this->tender = $this->w['tender'];
    $this->admin = companyAdminFor($this->company);
    $this->note = CommitmentNote::factory()->forTender($this->tender)->create(['number' => '2026NE000873']);
    $this->line1 = CommitmentNoteItem::factory()->forNote($this->note)->create(['tender_item_id' => $this->w['won1']->id, 'quantity' => '600.000', 'unit_price' => '46.00']);
    $this->line2 = CommitmentNoteItem::factory()->forNote($this->note)->create(['tender_item_id' => $this->w['won2']->id, 'quantity' => '1200.000', 'unit_price' => '17.50']);
    // Sem usuário logado o escopo de empresa esconde o produto: busca sem escopo.
    $this->product1 = Product::withoutGlobalScopes()->find($this->w['won1']->product_id);
    $this->product2 = Product::withoutGlobalScopes()->find($this->w['won2']->product_id);
    $this->supplier = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Brilho Sul']);
});

function purchaseBody($test, array $overrides = []): array
{
    return array_merge([
        'supplier' => $test->supplier->uuid, 'purchased_at' => '2026-10-05', 'unit_cost' => '29,50',
        'freight' => '850,00', 'delivery_days' => '10', 'estimated_tax_pct' => '8,5',
    ], $overrides);
}

function storePurchase($test, $line, array $body)
{
    return $test->actingAs($test->admin)->post(route('tenders.purchases.store', [$test->tender, $line]), $body);
}

it('registers a purchase with a server-calculated delivery date, audits it and shows the prototype margin', function () {
    storePurchase($this, $this->line1, purchaseBody($this, ['delivery_due_at' => '2000-01-01', 'company_id' => 999, 'supplier_id' => 999]))
        ->assertRedirect(route('tenders.post-sale.show', $this->tender))->assertSessionHas('status')->assertSessionHasNoErrors();

    $purchase = Purchase::withoutGlobalScopes()->firstOrFail();
    expect((string) $purchase->unit_cost)->toBe('29.50')->and((string) $purchase->freight)->toBe('850.00')
        ->and($purchase->delivery_due_at->toDateString())->toBe('2026-10-15')
        ->and($purchase->company_id)->toBe($this->company->id)->and($purchase->supplier_id)->toBe($this->supplier->id)
        ->and($purchase->created_by)->toBe($this->admin->id)
        ->and(AuditLog::query()->where('action', 'purchases.created')->count())->toBe(1);

    $page = $this->actingAs($this->admin)->get(route('tenders.post-sale.show', $this->tender))->assertOk();
    $page->assertSee('Brilho Sul')->assertSee('R$ 9.050,00 · 32,79%', false)->assertSee('1 de 2 itens')->assertSee('15/10');
});

it('edits the purchase of the same item instead of creating a second one and audits the change', function () {
    storePurchase($this, $this->line1, purchaseBody($this));
    storePurchase($this, $this->line1, purchaseBody($this, ['unit_cost' => '30,00', 'delivery_days' => '']))->assertSessionHasNoErrors();

    expect(Purchase::withoutGlobalScopes()->count())->toBe(1);
    $purchase = Purchase::withoutGlobalScopes()->firstOrFail();
    expect((string) $purchase->unit_cost)->toBe('30.00')->and($purchase->delivery_due_at)->toBeNull()
        ->and(AuditLog::query()->where('action', 'purchases.updated')->count())->toBe(1);

    $this->actingAs($this->admin)->get(route('tenders.purchases.create', [$this->tender, $this->line1]))->assertRedirect(route('tenders.purchases.edit', [$this->tender, $this->line1]));
    $this->actingAs($this->admin)->put(route('tenders.purchases.update', [$this->tender, $this->line1]), purchaseBody($this, ['freight' => '0']))->assertSessionHasNoErrors();
    expect((string) Purchase::withoutGlobalScopes()->firstOrFail()->freight)->toBe('0.00');
});

it('validates money, date, days and tax without rounding the input', function (array $override, string $field) {
    storePurchase($this, $this->line1, purchaseBody($this, $override))->assertSessionHasErrors($field);
    expect(Purchase::withoutGlobalScopes()->count())->toBe(0);
})->with([
    'cost zero' => [['unit_cost' => '0'], 'unit_cost'],
    'cost 3 decimals' => [['unit_cost' => '1,005'], 'unit_cost'],
    'freight negative' => [['freight' => '-1'], 'freight'],
    'tax over 99.99' => [['estimated_tax_pct' => '100'], 'estimated_tax_pct'],
    'days over 999' => [['delivery_days' => '1000'], 'delivery_days'],
    'bad date' => [['purchased_at' => 'ontem'], 'purchased_at'],
    'no supplier' => [['supplier' => ''], 'supplier'],
]);

it('resolves supplier and quote in the company scope and only an answered quote of the same product', function () {
    $other = Company::factory()->create();
    $foreignSupplier = Supplier::factory()->create(['company_id' => $other->id]);
    $foreignProduct = Product::factory()->create(['company_id' => $other->id]);
    $product = $this->product1;
    $otherProduct = $this->product2;
    $ok = Quote::factory()->for($product)->forSupplier($this->supplier)->answered('29.50', 10, '850.00')->create();
    $wrong = Quote::factory()->for($otherProduct)->forSupplier($this->supplier)->answered()->create();
    $waiting = Quote::factory()->for($product)->forSupplier($this->supplier)->create();
    $foreign = Quote::factory()->for($foreignProduct)->forSupplier($foreignSupplier)->answered()->create();

    storePurchase($this, $this->line1, purchaseBody($this, ['supplier' => $foreignSupplier->uuid]))->assertSessionHasErrors('supplier');
    storePurchase($this, $this->line1, purchaseBody($this, ['quote' => $wrong->uuid]))->assertSessionHasErrors(['quote' => 'O orçamento é de outro produto.']);
    storePurchase($this, $this->line1, purchaseBody($this, ['quote' => $waiting->uuid]))->assertSessionHasErrors('quote');
    storePurchase($this, $this->line1, purchaseBody($this, ['quote' => $foreign->uuid]))->assertSessionHasErrors('quote');
    expect(Purchase::withoutGlobalScopes()->count())->toBe(0);

    storePurchase($this, $this->line1, purchaseBody($this, ['quote' => $ok->uuid]))->assertSessionHasNoErrors();
    expect(Purchase::withoutGlobalScopes()->firstOrFail()->quote_id)->toBe($ok->id);
});

it('prefills cost, lead time and apportioned freight from the quote, and tax from the latest simulation', function () {
    $quote = Quote::factory()->for($this->product1)->forSupplier($this->supplier)->answered('29.50', 10, '1200.00')->create(['reference_quantity' => '1200.000']);
    PriceSimulation::factory()->standalone()->create(['company_id' => $this->company->id, 'tender_item_id' => $this->w['won1']->id, 'created_at' => now()->subDays(2), 'tax_pct' => '5.00']);
    PriceSimulation::factory()->standalone()->create(['company_id' => $this->company->id, 'tender_item_id' => $this->w['won1']->id, 'created_at' => now()->subDay(), 'tax_pct' => '8.50']);
    PriceSimulation::factory()->standalone()->create(['company_id' => $this->company->id, 'tender_item_id' => $this->w['won2']->id, 'tax_pct' => '3.00']);

    // Frete do orçamento: 1.200,00 para 1.200 un; o empenho é de 600 un => 600,00 (rateio, editável).
    $html = $this->actingAs($this->admin)->get(route('tenders.purchases.create', [$this->tender, $this->line1]).'?quote='.$quote->uuid)->assertOk()->getContent();
    expect($html)->toContain('name="unit_cost" type="text" value="29,50"')
        ->and($html)->toContain('name="freight" type="text" value="600,00"')
        ->and($html)->toContain('name="delivery_days" type="text" value="10"')
        ->and($html)->toContain('name="estimated_tax_pct" type="text" value="8,5"')
        ->and($html)->toContain($this->supplier->uuid);

    // Sem "Ver" na Calculadora: sem prefill do tributo.
    $noCalc = userWithPermissions($this->company, ['tenders' => ['view'], 'post_sale' => ['view', 'create'], 'financials' => ['view'], 'suppliers' => ['view'], 'quotes' => ['view']]);
    $html = $this->actingAs($noCalc)->get(route('tenders.purchases.create', [$this->tender, $this->line1]))->assertOk()->getContent();
    expect($html)->toContain('name="estimated_tax_pct" type="text" value=""');

    // Orçamento de outro produto / de outra empresa não preenche nada e avisa.
    $wrong = Quote::factory()->for($this->product2)->forSupplier($this->supplier)->answered()->create();
    $this->actingAs($this->admin)->get(route('tenders.purchases.create', [$this->tender, $this->line1]).'?quote='.$wrong->uuid)->assertOk()
        ->assertSee('O orçamento é de outro produto.')->assertDontSee('value="11,80"', false);
});

it('hides every purchase value and margin without Margens and explains the activity instead of the action', function () {
    PurchaseFactory::new()->forItem($this->line1)->forSupplier($this->supplier)->create(['unit_cost' => '29.50', 'freight' => '850.00', 'estimated_tax_pct' => '8.50']);
    $operator = memberFor($this->company, 'operator');

    $page = $this->actingAs($operator)->get(route('tenders.post-sale.show', $this->tender))->assertOk();
    $html = $page->getContent();
    $page->assertSee('exige acesso a “Margens e valores financeiros”', false)->assertSee('Brilho Sul')->assertSee('15/10')
        ->assertDontSee(route('tenders.purchases.create', [$this->tender, $this->line2]))->assertDontSee(route('tenders.purchases.edit', [$this->tender, $this->line1]));

    foreach (['29,50', '850,00', 'Margem bruta', 'Margem calculada', 'Consolidado', '32,79', '1.770.000', '9.050,00', 'Tributo estimado', 'Custo + frete'] as $secret) {
        expect($html)->not->toContain($secret);
    }

    // O passo Margem some do stepper; o da NF é real (A03a) e continua visível.
    $page->assertSee('Nota fiscal')->assertDontSee('4. Margem por item')->assertDontSee('em breve');
    $this->actingAs($operator)->get(route('tenders.purchases.create', [$this->tender, $this->line2]))->assertForbidden();
    $this->actingAs($operator)->post(route('tenders.purchases.store', [$this->tender, $this->line2]), purchaseBody($this))->assertForbidden();
    $this->actingAs($operator)->get(route('tenders.purchases.edit', [$this->tender, $this->line1]))->assertForbidden();
    $this->actingAs($operator)->put(route('tenders.purchases.update', [$this->tender, $this->line1]), purchaseBody($this))->assertForbidden();
    $this->actingAs($operator)->delete(route('tenders.purchases.destroy', [$this->tender, $this->line1]))->assertForbidden();
    expect((string) Purchase::withoutGlobalScopes()->firstOrFail()->unit_cost)->toBe('29.50');
});

it('requires financials.view on top of the post-sale action, and suppliers.view to create', function () {
    $needs = fn (array $matrix) => userWithPermissions($this->company, ['tenders' => ['view']] + $matrix);
    $full = ['post_sale' => ['view', 'create', 'update', 'delete'], 'financials' => ['view'], 'suppliers' => ['view']];

    $noFin = $needs(['post_sale' => $full['post_sale'], 'suppliers' => ['view']]);
    $noSup = $needs(['post_sale' => $full['post_sale'], 'financials' => ['view']]);
    $noCreate = $needs(['post_sale' => ['view', 'update', 'delete'], 'financials' => ['view'], 'suppliers' => ['view']]);
    $ok = $needs($full);

    foreach ([$noFin, $noSup, $noCreate] as $user) {
        $this->actingAs($user)->get(route('tenders.purchases.create', [$this->tender, $this->line1]))->assertForbidden();
    }
    $this->actingAs($ok)->get(route('tenders.purchases.create', [$this->tender, $this->line1]))->assertOk();

    PurchaseFactory::new()->forItem($this->line1)->forSupplier($this->supplier)->create();
    $this->actingAs($noFin)->delete(route('tenders.purchases.destroy', [$this->tender, $this->line1]))->assertForbidden();
    $this->actingAs($ok)->delete(route('tenders.purchases.destroy', [$this->tender, $this->line1]))->assertRedirect();
    expect(Purchase::withoutGlobalScopes()->count())->toBe(0)->and(AuditLog::query()->where('action', 'purchases.deleted')->count())->toBe(1);
});

it('shows the consolidated margin of the prototype with N de M items and dashes for incomplete items', function () {
    PurchaseFactory::new()->forItem($this->line1)->forSupplier($this->supplier)->create();
    $this->actingAs($this->admin)->get(route('tenders.post-sale.show', $this->tender))->assertOk()
        ->assertSee('R$ 9.050,00 · 32,79%', false)->assertSee('R$ 6.704,00 · 24,29%', false)->assertSee('1 de 2 itens');

    PurchaseFactory::new()->forItem($this->line2)->forSupplier($this->supplier)->create(['unit_cost' => '11.25', 'freight' => '600.00', 'delivery_days' => 7, 'estimated_tax_pct' => null]);
    $page = $this->actingAs($this->admin)->get(route('tenders.post-sale.show', $this->tender))->assertOk();
    $page->assertSee('R$ 15.950,00 · 32,82%', false)->assertSee('2 de 2 itens')->assertSee('1 de 2 itens')->assertSee('R$ 6.704,00 · 24,29%', false);
});

it('derives the stepper from existence only', function () {
    $steps = fn () => PostSaleProgress::steps(2, 2, 1, 2, ...func_get_args());
    $values = fn (array $s) => array_map(fn ($x) => $x->value, $s);
    expect($values($steps(0, 0)))->toBe(['commitment' => 'done', 'purchase' => 'pending', 'invoice' => 'pending', 'margin' => 'pending'])
        ->and($values($steps(1, 1)))->toBe(['commitment' => 'done', 'purchase' => 'in_progress', 'invoice' => 'pending', 'margin' => 'pending'])
        ->and($values($steps(2, 1)))->toBe(['commitment' => 'done', 'purchase' => 'done', 'invoice' => 'pending', 'margin' => 'in_progress'])
        // Compras completas com tributo estimado, mas sem NF: a margem continua em andamento (A03a, 2.8).
        ->and($values($steps(2, 2)))->toBe(['commitment' => 'done', 'purchase' => 'done', 'invoice' => 'pending', 'margin' => 'in_progress'])
        // NF existe, mas falta tributo real em um item: passo 3 e margem em andamento.
        ->and($values($steps(2, 2, 1, 2, 1)))->toBe(['commitment' => 'done', 'purchase' => 'done', 'invoice' => 'in_progress', 'margin' => 'in_progress'])
        // Tudo informado: passos 3 e 4 concluídos.
        ->and($values($steps(2, 2, 1, 2, 2)))->toBe(['commitment' => 'done', 'purchase' => 'done', 'invoice' => 'done', 'margin' => 'done'])
        ->and($values(PostSaleProgress::steps(2, 1, 0, 0, 0, 0)))->toBe(['commitment' => 'pending', 'purchase' => 'pending', 'invoice' => 'pending', 'margin' => 'pending'])
        ->and($values(PostSaleProgress::steps(2, 1, 1, 1, 0, 0)))->toBe(['commitment' => 'in_progress', 'purchase' => 'pending', 'invoice' => 'pending', 'margin' => 'pending']);
});

it('blocks removing a commitment line or deleting the note while a purchase exists, and releases it after the purchase is deleted', function () {
    PurchaseFactory::new()->forItem($this->line1)->forSupplier($this->supplier)->create();

    $this->actingAs($this->admin);
    expect($this->note->deletionBlockers())->toHaveCount(1);
    $this->actingAs($this->admin)->delete(route('tenders.commitment-notes.destroy', [$this->tender, $this->note]))->assertSessionHas('error');
    expect(CommitmentNote::withoutGlobalScopes()->count())->toBe(1)->and(AuditLog::query()->where('action', 'commitment_notes.delete_blocked')->count())->toBe(1);

    // Tirar o item 1 do empenho (só o item 2 fica no corpo) é recusado.
    $body = ['number' => '2026NE000873', 'issued_at' => '2026-10-02', 'items' => [['tender_item' => $this->w['won2']->uuid, 'quantity' => '1200', 'unit_price' => '17,50']]];
    $this->actingAs($this->admin)->put(route('tenders.commitment-notes.update', [$this->tender, $this->note]), $body)->assertSessionHasErrors('items');
    expect(CommitmentNoteItem::withoutGlobalScopes()->count())->toBe(2);

    // Fornecedor e orçamento usados em compra não saem.
    expect(Supplier::query()->find($this->supplier->id)->deletionBlockers())->toContain('Usado em 1 compra.');

    $this->actingAs($this->admin)->delete(route('tenders.purchases.destroy', [$this->tender, $this->line1]))->assertRedirect();
    $this->actingAs($this->admin)->put(route('tenders.commitment-notes.update', [$this->tender, $this->note]), $body)->assertSessionHasNoErrors();
    expect(CommitmentNoteItem::withoutGlobalScopes()->count())->toBe(1);
});

it('blocks deleting a quote used by a purchase', function () {
    $quote = Quote::factory()->for($this->product1)->forSupplier($this->supplier)->answered()->create();
    PurchaseFactory::new()->forItem($this->line1)->forSupplier($this->supplier)->create(['quote_id' => $quote->id]);

    $this->actingAs($this->admin);
    expect(Quote::query()->find($quote->id)->deletionBlockers())->toContain('Usado em 1 compra.');
});

it('does not return 500 when the freight apportionment overflows: empty freight with a notice (REV6-01)', function () {
    CommitmentNoteItem::withoutGlobalScopes()->whereKey($this->line1->id)->update(['quantity' => '9999999999.000']);
    $quote = Quote::factory()->for($this->product1)->forSupplier($this->supplier)->answered('1.00', 5, '99999999.99')->create(['reference_quantity' => '0.001']);

    $html = $this->actingAs($this->admin)->get(route('tenders.purchases.create', [$this->tender, $this->line1]).'?quote='.$quote->uuid)->assertOk()
        ->assertSee(__('post_sale.purchase.freight_not_apportioned'))->getContent();
    expect($html)->toContain('name="freight" type="text" value=""');

    // Na gravação, o estouro de R4–R8 é erro de validação, nunca 500.
    storePurchase($this, $this->line1, purchaseBody($this, ['unit_cost' => '99999999,99']))->assertSessionHasErrors('unit_cost');
    expect(Purchase::withoutGlobalScopes()->count())->toBe(0);
});

it('keeps normal freight apportionment unchanged', function () {
    $quote = Quote::factory()->for($this->product2)->forSupplier($this->supplier)->answered('11.25', 7, '600.00')->create(['reference_quantity' => '1200.000']);
    expect($this->actingAs($this->admin)->get(route('tenders.purchases.create', [$this->tender, $this->line2]).'?quote='.$quote->uuid)->getContent())->toContain('name="freight" type="text" value="600,00"');
});

it('never prints the supplier name without Suppliers.view in the purchase form and hides the register action (REV6-02, REV6-04)', function () {
    $quote = Quote::factory()->for($this->product1)->forSupplier($this->supplier)->answered()->create();
    PurchaseFactory::new()->forItem($this->line1)->forSupplier($this->supplier)->create(['quote_id' => $quote->id]);
    $user = userWithPermissions($this->company, ['tenders' => ['view'], 'post_sale' => ['view', 'update', 'create'], 'financials' => ['view'], 'quotes' => ['view']]);

    $this->actingAs($user)->get(route('tenders.purchases.edit', [$this->tender, $this->line1]))->assertOk()->assertDontSee('Brilho Sul');
    $this->actingAs($user)->get(route('tenders.purchases.edit', [$this->tender, $this->line1]).'?quote='.$quote->uuid)->assertOk()->assertDontSee('Brilho Sul');

    $page = $this->actingAs($user)->get(route('tenders.post-sale.show', $this->tender))->assertOk()->assertDontSee('Brilho Sul');
    $page->assertDontSee(route('tenders.purchases.create', [$this->tender, $this->line2]))->assertSee(__('post_sale.purchase.needs_suppliers_short'))
        ->assertSee(route('tenders.purchases.edit', [$this->tender, $this->line1]));
});

it('answers 403 before validating an invalid PUT without permission (REV6-03)', function () {
    PurchaseFactory::new()->forItem($this->line1)->forSupplier($this->supplier)->create();
    $noFinancials = userWithPermissions($this->company, ['tenders' => ['view'], 'post_sale' => ['view', 'update', 'create']]);
    $noUpdate = userWithPermissions($this->company, ['tenders' => ['view'], 'post_sale' => ['view'], 'financials' => ['view']]);

    foreach ([$noFinancials, $noUpdate] as $user) {
        $this->actingAs($user)->put(route('tenders.purchases.update', [$this->tender, $this->line1]), ['unit_cost' => 'lixo'])->assertForbidden();
    }
});

it('requires the purchase supplier to be the supplier of the chosen quote (REV6-05)', function () {
    $other = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Outro Fornecedor']);
    $quote = Quote::factory()->for($this->product1)->forSupplier($other)->answered()->create();

    storePurchase($this, $this->line1, purchaseBody($this, ['quote' => $quote->uuid]))
        ->assertSessionHasErrors(['supplier' => 'O fornecedor da compra deve ser o do orçamento escolhido.']);
    expect(Purchase::withoutGlobalScopes()->count())->toBe(0);

    storePurchase($this, $this->line1, purchaseBody($this, ['quote' => $quote->uuid, 'supplier' => $other->uuid]))->assertSessionHasNoErrors();
    expect(Purchase::withoutGlobalScopes()->firstOrFail()->supplier_id)->toBe($other->id);
});

it('survives forged array values in every purchase field without a 500 (REV6-06)', function () {
    foreach (['supplier', 'quote', 'purchased_at', 'unit_cost', 'freight', 'delivery_days', 'estimated_tax_pct'] as $field) {
        $this->actingAs($this->admin)->from(route('tenders.purchases.create', [$this->tender, $this->line1]))
            ->post(route('tenders.purchases.store', [$this->tender, $this->line1]), purchaseBody($this, [$field => ['x' => 'y']]))->assertRedirect();
        $this->actingAs($this->admin)->withSession(['_old_input' => []])->get(route('tenders.purchases.create', [$this->tender, $this->line1]))->assertOk();
    }
    expect(Purchase::withoutGlobalScopes()->count())->toBe(0);
});
