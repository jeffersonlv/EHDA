<?php

use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use Database\Factories\CommitmentNoteFactory;
use Database\Factories\InvoiceFactory;
use Illuminate\Support\Facades\Route;

/*
| A03a — isolamento A × B e A × A' das rotas da nota fiscal (NF alcançada pelo empenho; scopeBindings).
*/

function invoiceInventory(): array
{
    return ['tenders.invoices.create' => 'GET', 'tenders.invoices.store' => 'POST', 'tenders.invoices.edit' => 'GET', 'tenders.invoices.update' => 'PUT', 'tenders.invoices.destroy' => 'DELETE',
        // A03b: anexo da NF.
        'tenders.invoices.attachment.download' => 'GET', 'tenders.invoices.attachment.store' => 'POST', 'tenders.invoices.attachment.destroy' => 'DELETE'];
}

beforeEach(function () {
    $this->companyA = Company::factory()->create();
    $this->companyB = Company::factory()->create();
    $this->a = postSaleWorldFor($this->companyA, 'Alfa');
    $this->a2 = postSaleWorldFor($this->companyA, 'Alfa2');
    $this->b = postSaleWorldFor($this->companyB, 'Bravo');
    $make = function (array $world) {
        $note = CommitmentNoteFactory::new()->forTender($world['tender'])->create();
        CommitmentNoteItem::factory()->forNote($note)->create(['tender_item_id' => $world['won1']->id, 'quantity' => '10.000', 'unit_price' => '46.00']);

        return [$note, InvoiceFactory::new()->forNote($note)->withTax('9.25')->create(['number' => 'NF-ORIGINAL'])];
    };
    [$this->noteA] = $make($this->a);
    [$this->noteA2] = $make($this->a2);
    [$this->noteB] = $make($this->b);
    $this->adminA = companyAdminFor($this->companyA);
});

it('lists every invoice route in the inventory', function () {
    $names = collect(Route::getRoutes()->getRoutes())->map->getName()->filter(fn ($n) => is_string($n) && str_starts_with($n, 'tenders.invoices.'))->sort()->values()->all();

    expect($names)->toBe(collect(array_keys(invoiceInventory()))->sort()->values()->all());
});

it('answers 404 for the note of B and for a note of B or of another tender under a tender of A, leaving B intact', function () {
    $body = ['number' => 'HACK', 'issued_at' => '2026-10-20', 'amount' => '1,00'];

    foreach (invoiceInventory() as $name => $method) {
        $this->actingAs($this->adminA)->call($method, route($name, [$this->b['tender'], $this->noteB]), $body)->assertNotFound();
        $this->actingAs($this->adminA)->json($method, route($name, [$this->a['tender'], $this->noteB]), $body)->assertNotFound();
        $this->actingAs($this->adminA)->json($method, route($name, [$this->a['tender'], $this->noteA2]), $body)->assertNotFound();
    }

    expect(Invoice::withoutGlobalScopes()->where('company_id', $this->companyB->id)->count())->toBe(1)
        ->and(Invoice::withoutGlobalScopes()->where('company_id', $this->companyB->id)->first()->number)->toBe('NF-ORIGINAL')
        ->and(InvoiceItem::withoutGlobalScopes()->where('company_id', $this->companyB->id)->count())->toBe(1)
        ->and(Invoice::withoutGlobalScopes()->where('company_id', $this->companyA->id)->pluck('number')->unique()->all())->toBe(['NF-ORIGINAL']);
});

it('never shows the invoice or the post-sale export of B to a user of A', function () {
    $this->actingAs($this->adminA)->get(route('tenders.post-sale.export', $this->b['tender']))->assertNotFound();
    $this->actingAs($this->adminA)->get(route('tenders.post-sale.show', $this->b['tender']))->assertNotFound();
    expect(CommitmentNote::withoutGlobalScopes()->where('company_id', $this->companyB->id)->count())->toBe(1);
});
