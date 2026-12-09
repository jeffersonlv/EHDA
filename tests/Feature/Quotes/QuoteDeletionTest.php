<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Models\Tender;
use App\Models\TenderItem;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
| M3 — exclusão segura (tabela 2.7 do plano; acrescenta bloqueios às tabelas do M1 e do M2).
*/

beforeEach(function () {
    Storage::fake('local');
    $this->company = Company::factory()->create();
    $this->w = quoteWorldFor($this->company, 'Alfa');
    $this->admin = companyAdminFor($this->company);
    $this->row = fn (SupplierContact $c, ?string $name = null) => ['uuid' => $c->uuid, 'name' => $name ?? $c->name, 'email' => $c->email];
    $this->supplierPayload = function (array $contacts, array $extra = []) {
        $s = $this->w['supplier'];

        return array_merge(['name' => $s->name, 'legal_name' => $s->legal_name, 'cnpj' => $s->formattedCnpj(), 'active' => '1', 'contacts' => $contacts, 'primary_contact' => 0, 'product_uuids' => [$this->w['product']->uuid]], $extra);
    };
});

it('deletes a quote with its PDF after the commit and audits it', function () {
    $path = $this->w['quote']->datasheet_path;
    Storage::disk('local')->assertExists($path);

    $this->actingAs($this->admin)->delete(route('quotes.destroy', $this->w['quote']))->assertRedirect(route('quotes.index'))->assertSessionHas('undo');

    Storage::disk('local')->assertExists($path); // o PDF só sai no purge do desfazer
    $this->travel(61)->seconds();
    $this->artisan('ehda:purge-trash');

    expect(Quote::withoutGlobalScopes()->withTrashed()->count())->toBe(0)->and(AuditLog::where('action', 'quotes.deleted')->count())->toBe(1);
    Storage::disk('local')->assertMissing($path);
});

it('blocks deleting a supplier with any quote, awaiting or answered, and still allows deactivating it', function (bool $answered) {
    if ($answered) {
        $this->w['quote']->forceFill(['status' => 'answered', 'price' => '10.00', 'lead_time_days' => 5, 'answered_at' => now()->toDateString(), 'response_days' => 0])->save();
    }

    $this->actingAs($this->admin)->from(route('suppliers.show', $this->w['supplier']))->delete(route('suppliers.destroy', $this->w['supplier']))
        ->assertRedirect(route('suppliers.show', $this->w['supplier']))->assertSessionHas('error', 'Tem 1 orçamento. Desative o fornecedor em vez de excluir.');
    expect(Supplier::withoutGlobalScopes()->find($this->w['supplier']->id))->not->toBeNull()->and(AuditLog::where('action', 'suppliers.delete_blocked')->count())->toBe(1);

    $contacts = [($this->row)($this->w['contact'])];
    $this->actingAs($this->admin)->put(route('suppliers.update', $this->w['supplier']), ($this->supplierPayload)($contacts, ['active' => '0']))->assertSessionDoesntHaveErrors();
    expect(Supplier::withoutGlobalScopes()->find($this->w['supplier']->id)->active)->toBeFalse();
})->with(['awaiting' => [false], 'answered' => [true]]);

it('refuses removing a contact used in a quote and changes nothing at all', function () {
    $second = SupplierContact::factory()->create(['supplier_id' => $this->w['supplier']->id, 'name' => 'Segundo Contato']);
    $before = SupplierContact::withoutGlobalScopes()->where('supplier_id', $this->w['supplier']->id)->orderBy('id')->get(['id', 'name', 'is_primary'])->toArray();

    // Remove o contato do orçamento, renomeia o outro e o torna principal: nada disso pode valer.
    $contacts = [($this->row)($second, 'Renomeado')];
    $this->actingAs($this->admin)->put(route('suppliers.update', $this->w['supplier']), ($this->supplierPayload)($contacts, ['name' => 'Outro Nome']))
        ->assertSessionHasErrors(['contacts' => 'O contato '.$this->w['contact']->name.' está em 1 orçamento e não pode ser removido.']);

    expect(SupplierContact::withoutGlobalScopes()->where('supplier_id', $this->w['supplier']->id)->orderBy('id')->get(['id', 'name', 'is_primary'])->toArray())->toBe($before)
        ->and(Supplier::withoutGlobalScopes()->find($this->w['supplier']->id)->name)->toBe($this->w['supplier']->name);

    $log = AuditLog::where('action', 'supplier_contacts.delete_blocked')->firstOrFail();
    expect($log->meta)->not->toHaveKey('name')->and(json_encode($log->meta))->not->toContain($this->w['contact']->name);
});

it('still removes a contact that no quote uses, and lets the used one stop being primary', function () {
    $second = SupplierContact::factory()->create(['supplier_id' => $this->w['supplier']->id, 'name' => 'Sem Orçamento']);
    $used = $this->w['contact'];

    // Principal passa a ser o segundo; o usado continua na lista.
    $this->actingAs($this->admin)->put(route('suppliers.update', $this->w['supplier']), ($this->supplierPayload)([($this->row)($used), ($this->row)($second)], ['primary_contact' => 1]))->assertSessionDoesntHaveErrors();
    expect(SupplierContact::withoutGlobalScopes()->find($used->id)->is_primary)->toBeFalse()->and(SupplierContact::withoutGlobalScopes()->find($second->id)->is_primary)->toBeTrue();

    $this->actingAs($this->admin)->put(route('suppliers.update', $this->w['supplier']), ($this->supplierPayload)([($this->row)($used)]))->assertSessionDoesntHaveErrors();
    expect(SupplierContact::withoutGlobalScopes()->find($second->id))->toBeNull();
});

it('blocks deleting a product with quotes', function () {
    $product = Product::factory()->create(['company_id' => $this->company->id]);
    Quote::factory()->forSupplier($this->w['supplier'], $this->w['contact'])->state(['product_id' => $product->id])->create();
    Quote::factory()->forSupplier($this->w['supplier'], $this->w['contact'])->state(['product_id' => $product->id])->create();

    $this->actingAs($this->admin)->from(route('products.edit', $product))->delete(route('products.destroy', $product))
        ->assertRedirect(route('products.edit', $product))->assertSessionHas('error', 'Tem 2 orçamentos.');
    expect(Product::withoutGlobalScopes()->find($product->id))->not->toBeNull()->and(AuditLog::where('action', 'products.delete_blocked')->count())->toBe(1);
});

it('keeps a tender item with quotes: it cannot leave nor change product, but quantity and unit may change', function () {
    $tender = $this->w['tender'];
    $item = $this->w['item'];
    $base = fn (array $rows) => tenderPayload($this->w['publicBody'], $rows, ['number' => $tender->number]);
    $row = ['uuid' => $item->uuid, 'number' => 1, 'product' => $this->w['product']->uuid, 'quantity' => '500', 'unit' => 'Caixa'];

    $this->actingAs($this->admin)->put(route('tenders.update', $tender), $base([$row]))->assertSessionDoesntHaveErrors();
    $fresh = TenderItem::withoutGlobalScopes()->find($item->id);
    expect($fresh->quantity)->toBe('500.000')->and($fresh->unit)->toBe('Caixa');

    $other = Product::factory()->create(['company_id' => $this->company->id]);
    $this->actingAs($this->admin)->put(route('tenders.update', $tender), $base([['product' => $other->uuid] + $row]))->assertSessionHasErrors('items.0.product');
    expect(TenderItem::withoutGlobalScopes()->find($item->id)->product_id)->toBe($this->w['product']->id);

    $this->actingAs($this->admin)->put(route('tenders.update', $tender), $base([['number' => 2, 'product' => $other->uuid, 'quantity' => '1', 'unit' => '']]))
        ->assertSessionHasErrors(['items' => 'O item 1 tem orçamentos vinculados e não pode ser removido.']);
    expect(TenderItem::withoutGlobalScopes()->find($item->id))->not->toBeNull();
});

it('blocks deleting a tender with an item that has quotes, but a tender without them is deleted as before', function () {
    $this->actingAs($this->admin)->from(route('tenders.show', $this->w['tender']))->delete(route('tenders.destroy', $this->w['tender']))
        ->assertRedirect(route('tenders.show', $this->w['tender']))->assertSessionHas('error', '1 item tem orçamentos vinculados.');
    expect(Tender::withoutGlobalScopes()->find($this->w['tender']->id))->not->toBeNull()->and(AuditLog::where('action', 'tenders.delete_blocked')->count())->toBe(1);

    // Excluindo o orçamento, o edital pode ser excluído.
    $this->actingAs($this->admin)->delete(route('quotes.destroy', $this->w['quote']))->assertRedirect();
    $this->actingAs($this->admin)->delete(route('tenders.destroy', $this->w['tender']))->assertRedirect(route('tenders.index'));
    expect(Tender::withoutGlobalScopes()->find($this->w['tender']->id))->toBeNull();
});

it('has restrict foreign keys as a safety net against direct deletes', function (string $table, int $id) {
    expect(fn () => DB::table($table)->where('id', $id)->delete())->toThrow(QueryException::class);
})->with([
    'products' => fn () => ['products', test()->w['product']->id],
    'suppliers' => fn () => ['suppliers', test()->w['supplier']->id],
    'supplier contacts' => fn () => ['supplier_contacts', test()->w['contact']->id],
    'tender items' => fn () => ['tender_items', test()->w['item']->id],
]);
