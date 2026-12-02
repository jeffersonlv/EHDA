<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Quote;
use App\Models\Supplier;
use App\Models\SupplierContact;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
| M3 — solicitar orçamento (plano 5.3): um orçamento por fornecedor, na mesma transação.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->company = Company::factory()->create();
    $this->w = cadastrosFor($this->company, 'Alfa');
    $this->product = $this->w['product'];
    // Três fornecedores do produto; o segundo tem um contato extra (não principal).
    $this->suppliers = collect([$this->w['supplier']]);
    foreach (['Beta', 'Gama'] as $name) {
        $supplier = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => "Fornecedor {$name}"]);
        SupplierContact::factory()->primary()->create(['supplier_id' => $supplier->id, 'name' => "Principal {$name}"]);
        $supplier->products()->attach($this->product->id);
        $this->suppliers->push($supplier);
    }
    $this->extraContact = SupplierContact::factory()->create(['supplier_id' => $this->suppliers[1]->id, 'name' => 'Secundário Beta']);
    $this->admin = companyAdminFor($this->company);
    $this->payload = function (array $overrides = []) {
        $contacts = [];
        foreach ($this->suppliers as $supplier) {
            $contacts[$supplier->uuid] = SupplierContact::withoutGlobalScopes()->where('supplier_id', $supplier->id)->where('is_primary', true)->value('uuid');
        }

        return quotePayload($this->company, ['product' => $this->product, 'supplier' => $this->w['supplier'], 'contact' => $this->w['contact']], array_merge([
            'suppliers' => $this->suppliers->pluck('uuid')->all(),
            'contacts' => $contacts,
        ], $overrides));
    };
});

function quoteCount(): int
{
    return Quote::withoutGlobalScopes()->count();
}

it('creates one awaiting quote per supplier with consecutive numbers and the shared conditions', function () {
    $contacts = [$this->suppliers[0]->uuid => $this->w['contact']->uuid, $this->suppliers[1]->uuid => $this->extraContact->uuid, $this->suppliers[2]->uuid => SupplierContact::withoutGlobalScopes()->where('supplier_id', $this->suppliers[2]->id)->value('uuid')];

    $this->actingAs($this->admin)->post(route('quotes.store'), ($this->payload)([
        'contacts' => $contacts, 'reference_quantity' => '12,5', 'unit' => 'Galão', 'target_price' => '11,50', 'target_lead_time_days' => '10', 'target_freight' => '0',
    ]))->assertRedirect(route('quotes.index', ['tab' => 'awaiting', 'product' => $this->product->uuid]))
        ->assertSessionHas('status', fn ($m) => str_contains($m, '3 solicitações criadas: ORC-0001, ORC-0002, ORC-0003'));

    $quotes = Quote::withoutGlobalScopes()->orderBy('number')->get();
    expect($quotes)->toHaveCount(3)
        ->and($quotes->pluck('number')->all())->toBe([1, 2, 3])
        ->and($quotes->pluck('status.value')->unique()->all())->toBe(['awaiting'])
        ->and($quotes->pluck('reference_quantity')->unique()->all())->toBe(['12.500'])
        ->and($quotes->pluck('target_price')->unique()->all())->toBe(['11.50'])
        ->and($quotes->pluck('requested_by')->unique()->all())->toBe([$this->admin->id])
        ->and($quotes[1]->contact_id)->toBe($this->extraContact->id)
        ->and($quotes[0]->contact_id)->toBe($this->w['contact']->id)
        ->and($quotes->pluck('product_id')->unique()->all())->toBe([$this->product->id])
        ->and(AuditLog::where('action', 'quotes.created')->count())->toBe(3);
});

it('defaults the contact to the primary one in the form and marks suppliers without contact as disabled', function () {
    $noContact = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Fornecedor Sem Contato']);
    $noContact->products()->attach($this->product->id);

    $html = $this->actingAs($this->admin)->get(route('quotes.create', ['product' => $this->product->uuid]))->assertOk()->getContent();

    expect($html)->toContain('Principal Beta')->and($html)->toContain('Secundário Beta')
        ->and($html)->toContain('Cadastre um contato antes de solicitar')
        ->and($html)->toContain('Cadastrar contato');
    // O contato principal vem selecionado.
    expect($html)->toMatch('/<option value="'.preg_quote(SupplierContact::withoutGlobalScopes()->where('supplier_id', $this->suppliers[1]->id)->where('is_primary', true)->value('uuid'), '/').'"\s+selected/');

    $this->actingAs($this->admin)->post(route('quotes.store'), ($this->payload)(['suppliers' => [$noContact->uuid], 'contacts' => []]))->assertSessionHasErrors('contacts.'.$noContact->uuid);
    expect(quoteCount())->toBe(0);
});

it('prefills product, quantity and unit from a tender item and inherits the unit when empty', function () {
    $world = quoteWorldFor($this->company, 'Edital');
    $this->actingAs($this->admin)->get(route('quotes.create', ['tender_item' => $world['item']->uuid]))->assertOk()
        ->assertSee('value="400"', false)->assertSee('value="Galão"', false)->assertSee('PE Edital/2026 · item 1 (400 Galão)');

    $before = quoteCount();
    $this->actingAs($this->admin)->post(route('quotes.store'), quotePayload($this->company, $world, ['tender_item' => $world['item']->uuid, 'unit' => '']))->assertRedirect();
    $created = Quote::withoutGlobalScopes()->orderByDesc('id')->first();
    expect(quoteCount())->toBe($before + 1)->and($created->tender_item_id)->toBe($world['item']->id)->and($created->unit)->toBe('Galão');

    // Sem item e sem unidade informada: a unidade do produto.
    $this->actingAs($this->admin)->post(route('quotes.store'), ($this->payload)(['suppliers' => [$this->suppliers[0]->uuid], 'unit' => '']))->assertRedirect();
    expect(Quote::withoutGlobalScopes()->orderByDesc('id')->first()->unit)->toBe($this->product->unit);
});

it('errors when there is no unit anywhere', function () {
    $this->product->forceFill(['unit' => ''])->save();

    $this->actingAs($this->admin)->post(route('quotes.store'), ($this->payload)(['unit' => '']))->assertSessionHasErrors(['unit' => 'Informe a unidade.']);
    expect(quoteCount())->toBe(0);
});

it('validates quantity, date and the number of suppliers', function () {
    $this->actingAs($this->admin);

    foreach (['0', '-3', 'abc', '', '1,2345'] as $quantity) {
        $this->post(route('quotes.store'), ($this->payload)(['reference_quantity' => $quantity]))->assertSessionHasErrors('reference_quantity');
    }

    $this->post(route('quotes.store'), ($this->payload)(['requested_at' => $this->company->today()->addDay()->toDateString()]))
        ->assertSessionHasErrors(['requested_at' => 'A data da solicitação não pode ser futura.']);
    $this->post(route('quotes.store'), ($this->payload)(['suppliers' => [], 'contacts' => []]))->assertSessionHasErrors(['suppliers' => 'Selecione ao menos um fornecedor.']);

    $many = [];
    $contacts = [];
    for ($i = 0; $i < 21; $i++) {
        $supplier = Supplier::factory()->create(['company_id' => $this->company->id]);
        $contacts[$supplier->uuid] = SupplierContact::factory()->primary()->create(['supplier_id' => $supplier->id])->uuid;
        $many[] = $supplier->uuid;
    }
    $this->post(route('quotes.store'), ($this->payload)(['suppliers' => $many, 'contacts' => $contacts]))->assertSessionHasErrors('suppliers');
    $this->post(route('quotes.store'), ($this->payload)(['suppliers' => array_slice($many, 0, 20), 'contacts' => $contacts]))->assertRedirect();
    expect(quoteCount())->toBe(20);

    // Data passada é aceita (cadastro de pedidos já feitos).
    $this->post(route('quotes.store'), ($this->payload)(['suppliers' => [$this->suppliers[0]->uuid], 'requested_at' => '2026-01-10']))->assertRedirect();
    expect(Quote::withoutGlobalScopes()->orderByDesc('id')->first()->requested_at->toDateString())->toBe('2026-01-10');
});

it('accepts a supplier from another segment without creating a product link', function () {
    $other = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Fornecedor Outro Segmento']);
    $contact = SupplierContact::factory()->primary()->create(['supplier_id' => $other->id]);

    $this->actingAs($this->admin)->get(route('quotes.create', ['product' => $this->product->uuid]))->assertOk()
        ->assertDontSee('Fornecedor Outro Segmento')->assertSee('Mostrar fornecedores de outros segmentos');
    $this->actingAs($this->admin)->get(route('quotes.create', ['product' => $this->product->uuid, 'all' => 1]))->assertOk()->assertSee('Fornecedor Outro Segmento');

    $this->actingAs($this->admin)->post(route('quotes.store'), ($this->payload)(['suppliers' => [$other->uuid], 'contacts' => [$other->uuid => $contact->uuid]]))->assertRedirect();

    expect(quoteCount())->toBe(1)
        ->and(DB::table('product_supplier')->where('supplier_id', $other->id)->count())->toBe(0);
});

it('allows a new request to a supplier with an awaiting quote and shows the badge', function () {
    Quote::factory()->forSupplier($this->suppliers[0], $this->w['contact'])->state(['product_id' => $this->product->id, 'requested_at' => '2026-11-22'])->create();

    $this->actingAs($this->admin)->get(route('quotes.create', ['product' => $this->product->uuid]))->assertOk()->assertSee('Aguardando desde 22/11');
    $this->actingAs($this->admin)->post(route('quotes.store'), ($this->payload)(['suppliers' => [$this->suppliers[0]->uuid]]))->assertRedirect();

    expect(Quote::withoutGlobalScopes()->where('supplier_id', $this->suppliers[0]->id)->count())->toBe(2);
});

it('rolls everything back when one supplier of the batch fails', function () {
    $contacts = [
        $this->suppliers[0]->uuid => $this->w['contact']->uuid,
        $this->suppliers[1]->uuid => $this->extraContact->uuid,
        // O terceiro com o contato de outro fornecedor: o serviço recusa depois de criar os dois primeiros.
        $this->suppliers[2]->uuid => $this->w['contact']->uuid,
    ];

    $this->actingAs($this->admin)->post(route('quotes.store'), ($this->payload)(['contacts' => $contacts]))->assertSessionHasErrors('contacts.'.$this->suppliers[2]->uuid);

    expect(quoteCount())->toBe(0)->and(AuditLog::where('action', 'quotes.created')->count())->toBe(0);
});

it('keeps old input and the entered values when validation fails', function () {
    $this->actingAs($this->admin)->from(route('quotes.create', ['product' => $this->product->uuid]))
        ->post(route('quotes.store'), ($this->payload)(['reference_quantity' => '0', 'target_price' => '11,50']))
        ->assertRedirect(route('quotes.create', ['product' => $this->product->uuid]));

    $this->actingAs($this->admin)->get(route('quotes.create', ['product' => $this->product->uuid]))->assertSee('value="11,50"', false);
});

it('lists only active suppliers of the product and loads the form without a product', function () {
    $inactive = Supplier::factory()->inactive()->create(['company_id' => $this->company->id, 'name' => 'Fornecedor Inativo']);
    $inactive->products()->attach($this->product->id);
    SupplierContact::factory()->primary()->create(['supplier_id' => $inactive->id]);

    $this->actingAs($this->admin)->get(route('quotes.create', ['product' => $this->product->uuid]))->assertOk()->assertDontSee('Fornecedor Inativo')->assertSee('Fornecedor Beta');
    $this->actingAs($this->admin)->get(route('quotes.create'))->assertOk()->assertSee('Escolha o produto ou serviço');
    $this->actingAs($this->admin)->get(route('quotes.create', ['product' => 'not-a-uuid']))->assertOk();
});
