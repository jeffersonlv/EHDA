<?php

use App\Models\CommitmentNoteItem;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Supplier;
use Database\Factories\CommitmentNoteFactory;
use Database\Factories\PurchaseFactory;
use Illuminate\Support\Facades\Route;

/*
| M5b — isolamento A × B e A × A' das rotas de compra (compra alcançada pelo item de empenho; scopeBindings).
*/

function m5bInventory(): array
{
    return ['tenders.purchases.create' => 'GET', 'tenders.purchases.store' => 'POST', 'tenders.purchases.edit' => 'GET', 'tenders.purchases.update' => 'PUT', 'tenders.purchases.destroy' => 'DELETE', 'tenders.purchases.received' => 'PATCH', 'tenders.purchases.unreceived' => 'DELETE'];
}

function m5bBody(Supplier $supplier): array
{
    return ['supplier' => $supplier->uuid, 'purchased_at' => '2026-10-05', 'unit_cost' => '1,00', 'freight' => '0', 'delivery_days' => '3', 'estimated_tax_pct' => '5'];
}

beforeEach(function () {
    $this->companyA = Company::factory()->create();
    $this->companyB = Company::factory()->create();
    $this->a = postSaleWorldFor($this->companyA, 'Alfa');
    $this->a2 = postSaleWorldFor($this->companyA, 'Alfa2');
    $this->b = postSaleWorldFor($this->companyB, 'Bravo');
    $make = function (array $world) {
        $note = CommitmentNoteFactory::new()->forTender($world['tender'])->create();
        $line = CommitmentNoteItem::factory()->forNote($note)->create(['tender_item_id' => $world['won1']->id, 'quantity' => '10.000', 'unit_price' => '46.00']);
        $supplier = Supplier::factory()->create(['company_id' => $note->company_id, 'name' => 'Fornecedor '.$note->company_id]);

        return [$line, $supplier, PurchaseFactory::new()->forItem($line)->forSupplier($supplier)->create(['unit_cost' => '77.77'])];
    };
    [$this->lineA, $this->supplierA] = $make($this->a);
    [$this->lineA2, $this->supplierA2] = $make($this->a2);
    [$this->lineB, $this->supplierB] = $make($this->b);
    $this->adminA = companyAdminFor($this->companyA);
});

it('lists every purchase route in the inventory', function () {
    $names = collect(Route::getRoutes()->getRoutes())->map->getName()->filter(fn ($n) => is_string($n) && str_starts_with($n, 'tenders.purchases.'))->sort()->values()->all();

    expect($names)->toBe(collect(array_keys(m5bInventory()))->sort()->values()->all());
});

it('answers 404 for the tender of B and for the line of B under a tender of A, leaving B intact', function () {
    foreach (m5bInventory() as $name => $method) {
        $body = m5bBody($this->supplierB);
        $this->actingAs($this->adminA)->call($method, route($name, [$this->b['tender'], $this->lineB]), $body)->assertNotFound();
        $this->actingAs($this->adminA)->json($method, route($name, [$this->a['tender'], $this->lineB]), $body)->assertNotFound();
    }

    expect(Purchase::withoutGlobalScopes()->where('company_id', $this->companyB->id)->count())->toBe(1)
        ->and((string) Purchase::withoutGlobalScopes()->where('company_id', $this->companyB->id)->first()->unit_cost)->toBe('77.77');
});

it('answers 404 for a line of another tender of the same company (A x A\')', function () {
    foreach (m5bInventory() as $name => $method) {
        $this->actingAs($this->adminA)->call($method, route($name, [$this->a['tender'], $this->lineA2]), m5bBody($this->supplierA))->assertNotFound();
    }

    expect((string) Purchase::withoutGlobalScopes()->where('commitment_note_item_id', $this->lineA2->id)->first()->unit_cost)->toBe('77.77')
        ->and(Purchase::withoutGlobalScopes()->count())->toBe(3);
});

it('never shows company B data in the purchase pages and post-sale of A', function () {
    $needles = [$this->b['tender']->uuid, $this->supplierB->uuid, 'Fornecedor '.$this->companyB->id, $this->lineB->uuid];

    foreach ([route('tenders.post-sale.show', $this->a['tender']), route('tenders.purchases.edit', [$this->a['tender'], $this->lineA])] as $url) {
        $html = $this->actingAs($this->adminA)->get($url)->assertOk()->getContent();

        foreach ($needles as $needle) {
            expect($html)->not->toContain($needle);
        }
    }
});

it('ignores forged company, supplier of B and delivery date in the body', function () {
    $this->actingAs($this->adminA)->delete(route('tenders.purchases.destroy', [$this->a['tender'], $this->lineA]));
    $this->actingAs($this->adminA)->post(route('tenders.purchases.store', [$this->a['tender'], $this->lineA]), m5bBody($this->supplierB) + ['company_id' => $this->companyB->id])->assertSessionHasErrors('supplier');
    $this->actingAs($this->adminA)->post(route('tenders.purchases.store', [$this->a['tender'], $this->lineA]), m5bBody($this->supplierA) + ['company_id' => $this->companyB->id, 'delivery_due_at' => '2030-01-01'])->assertSessionHasNoErrors();

    $purchase = Purchase::withoutGlobalScopes()->where('commitment_note_item_id', $this->lineA->id)->firstOrFail();
    expect($purchase->company_id)->toBe($this->companyA->id)->and($purchase->delivery_due_at->toDateString())->toBe('2026-10-08');
});
