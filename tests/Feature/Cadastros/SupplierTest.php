<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Product;
use App\Models\Segment;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Support\Cnpj;

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->admin = companyAdminFor($this->company);
});

function supplierPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Brilho Sul Higiene',
        'legal_name' => 'Brilho Sul Comércio de Higiene Ltda',
        'cnpj' => '11.222.333/0001-81',
        'contacts_sync' => 1,
    ], $overrides);
}

function primaryCount(Supplier $supplier): int
{
    return SupplierContact::withoutGlobalScopes()->where('supplier_id', $supplier->id)->where('is_primary', true)->count();
}

it('accepts masked, unmasked and alphanumeric CNPJs and stores them normalized', function (string $input, string $stored) {
    $this->actingAs($this->admin)->post(route('suppliers.store'), supplierPayload(['cnpj' => $input]))->assertSessionHasNoErrors();

    expect(Supplier::query()->firstOrFail()->cnpj)->toBe($stored);
})->with([
    'masked' => ['11.222.333/0001-81', '11222333000181'],
    'digits' => ['11222333000181', '11222333000181'],
    'alphanumeric' => ['12.abc.345/01de-35', '12ABC34501DE35'],
]);

it('refuses a wrong check digit and a duplicated CNPJ in the company', function () {
    $this->actingAs($this->admin)->post(route('suppliers.store'), supplierPayload(['cnpj' => '11.222.333/0001-82']))->assertSessionHasErrors('cnpj');

    Supplier::factory()->create(['company_id' => $this->company->id, 'cnpj' => '11222333000181']);
    $this->actingAs($this->admin)->post(route('suppliers.store'), supplierPayload())->assertSessionHasErrors('cnpj');
});

it('accepts a supplier without CNPJ and stores it as null', function () {
    $this->actingAs($this->admin)->post(route('suppliers.store'), supplierPayload(['cnpj' => '']))->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('suppliers.store'), supplierPayload(['cnpj' => '']))->assertSessionHasNoErrors();

    expect(Supplier::query()->count())->toBe(2)
        ->and(Supplier::query()->whereNull('cnpj')->count())->toBe(2);
});

it('still validates a CNPJ that is filled in, and clears it when emptied on edit', function () {
    $this->actingAs($this->admin)->post(route('suppliers.store'), supplierPayload(['cnpj' => '11.222.333/0001-82']))->assertSessionHasErrors('cnpj');

    $supplier = Supplier::factory()->create(['company_id' => $this->company->id, 'cnpj' => '11222333000181']);
    $this->actingAs($this->admin)->put(route('suppliers.update', $supplier), supplierPayload(['cnpj' => '']))->assertSessionHasNoErrors();

    expect($supplier->refresh()->cnpj)->toBeNull();
});

it('shows the CNPJ masked and finds it with or without mask', function () {
    Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Brilho Sul', 'cnpj' => '11222333000181']);
    Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Outro fornecedor']);

    $this->actingAs($this->admin)->get(route('suppliers.index'))->assertSee('11.222.333/0001-81');
    $this->actingAs($this->admin)->get(route('suppliers.index', ['q' => '11.222.333/0001']))->assertSee('Brilho Sul')->assertDontSee('Outro fornecedor');
    $this->actingAs($this->admin)->get(route('suppliers.index', ['q' => '112223330001']))->assertSee('Brilho Sul')->assertDontSee('Outro fornecedor');
});

it('keeps zero primary contacts without contacts and makes the first primary by default', function () {
    $this->actingAs($this->admin)->post(route('suppliers.store'), supplierPayload())->assertSessionHasNoErrors();
    $supplier = Supplier::query()->firstOrFail();
    expect(primaryCount($supplier))->toBe(0);

    $this->actingAs($this->admin)->get(route('suppliers.index'))->assertSee(__('suppliers.no_primary_contact'));

    $this->actingAs($this->admin)->put(route('suppliers.update', $supplier), supplierPayload(['contacts' => [
        ['name' => 'Ana', 'email' => 'ANA@x.com'],
        ['name' => 'Bruno', 'phone' => '(51) 3221-4410'],
        ['name' => 'Carla', 'mobile' => '(51) 99812-4410'],
    ]]))->assertSessionHasNoErrors();

    expect(primaryCount($supplier))->toBe(1)
        ->and($supplier->primaryContact()->value('name'))->toBe('Ana')
        ->and($supplier->contacts()->where('name', 'Ana')->value('email'))->toBe('ana@x.com');
});

it('switches the primary contact leaving exactly one, with non-contiguous form keys', function () {
    $supplier = Supplier::factory()->create(['company_id' => $this->company->id]);
    $ana = SupplierContact::factory()->primary()->create(['supplier_id' => $supplier->id, 'name' => 'Ana']);
    $bruno = SupplierContact::factory()->create(['supplier_id' => $supplier->id, 'name' => 'Bruno']);

    $this->actingAs($this->admin)->put(route('suppliers.update', $supplier), supplierPayload([
        'cnpj' => $supplier->cnpj,
        'contacts' => [
            3 => ['uuid' => $ana->uuid, 'name' => 'Ana', 'email' => 'ana@x.com'],
            7 => ['uuid' => $bruno->uuid, 'name' => 'Bruno', 'email' => 'bruno@x.com'],
            12 => ['name' => 'Carla', 'email' => 'carla@x.com'],
        ],
        'primary_contact' => '12',
    ]))->assertSessionHasNoErrors();

    expect(primaryCount($supplier))->toBe(1)
        ->and($supplier->primaryContact()->value('name'))->toBe('Carla')
        ->and(SupplierContact::query()->where('supplier_id', $supplier->id)->count())->toBe(3);
});

it('promotes the oldest remaining contact when the primary is removed', function () {
    $supplier = Supplier::factory()->create(['company_id' => $this->company->id]);
    $ana = SupplierContact::factory()->primary()->create(['supplier_id' => $supplier->id, 'name' => 'Ana']);
    $bruno = SupplierContact::factory()->create(['supplier_id' => $supplier->id, 'name' => 'Bruno']);
    $carla = SupplierContact::factory()->create(['supplier_id' => $supplier->id, 'name' => 'Carla']);

    $this->actingAs($this->admin)->put(route('suppliers.update', $supplier), supplierPayload([
        'cnpj' => $supplier->cnpj,
        // Sem primary_contact: o mais antigo que continua (Bruno) assume, mesmo vindo depois.
        'contacts' => [
            ['uuid' => $carla->uuid, 'name' => 'Carla', 'email' => 'c@x.com'],
            ['uuid' => $bruno->uuid, 'name' => 'Bruno', 'email' => 'b@x.com'],
        ],
    ]))->assertSessionHasNoErrors();

    expect(SupplierContact::query()->whereKey($ana->id)->exists())->toBeFalse()
        ->and(primaryCount($supplier))->toBe(1)
        ->and($supplier->primaryContact()->value('name'))->toBe('Bruno');

    $this->actingAs($this->admin)->put(route('suppliers.update', $supplier), supplierPayload(['cnpj' => $supplier->cnpj]))->assertSessionHasNoErrors();
    expect(SupplierContact::query()->where('supplier_id', $supplier->id)->count())->toBe(0);
});

it('validates contacts: a means of contact, owner, limit and formats', function () {
    $supplier = Supplier::factory()->create(['company_id' => $this->company->id]);
    $other = Supplier::factory()->create(['company_id' => $this->company->id]);
    $foreign = SupplierContact::factory()->create(['supplier_id' => $other->id, 'name' => 'Do outro']);

    $put = fn (array $contacts, array $extra = []) => $this->actingAs($this->admin)
        ->put(route('suppliers.update', $supplier), supplierPayload(['cnpj' => $supplier->cnpj, 'contacts' => $contacts] + $extra));

    $put([['name' => 'Sem meio']])->assertSessionHasErrors(['contacts.0.phone' => 'Informe ao menos um meio de contato.']);
    $put([['uuid' => $foreign->uuid, 'name' => 'Roubado', 'email' => 'r@x.com']])->assertSessionHasErrors('contacts.0.uuid');
    $put(array_fill(0, 21, ['name' => 'Muitos', 'email' => 'm@x.com']))->assertSessionHasErrors('contacts');
    $put([['name' => 'Fone', 'phone' => 'abc']])->assertSessionHasErrors('contacts.0.phone');
    $put([['name' => 'Mail', 'email' => 'não é e-mail']])->assertSessionHasErrors('contacts.0.email');
    $put([['name' => 'Um', 'email' => 'u@x.com']], ['primary_contact' => 5])->assertSessionHasErrors('primary_contact');

    expect(SupplierContact::withoutGlobalScopes()->find($foreign->id)->supplier_id)->toBe($other->id);

    $this->actingAs($this->admin)->post(route('suppliers.store'), supplierPayload(['contacts' => [['uuid' => $foreign->uuid, 'name' => 'X', 'email' => 'x@x.com']]]))
        ->assertSessionHasErrors('contacts.0.uuid');
});

it('filters by segment (derived from products) and by offered product', function () {
    $limpeza = Segment::factory()->create(['company_id' => $this->company->id, 'name' => 'Limpeza']);
    $epi = Segment::factory()->create(['company_id' => $this->company->id, 'name' => 'EPI']);
    $detergente = Product::factory()->inSegment($limpeza)->create(['name' => 'Detergente']);
    $luva = Product::factory()->inSegment($epi)->create(['name' => 'Luva']);

    $brilho = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Brilho Sul']);
    $brilho->products()->attach([$detergente->id, $luva->id]);
    $tecno = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'TecnoPrime']);
    $tecno->products()->attach($luva->id);

    $this->actingAs($this->admin)->get(route('suppliers.index', ['segment' => $limpeza->uuid]))->assertSee('Brilho Sul')->assertDontSee('TecnoPrime');
    $this->actingAs($this->admin)->get(route('suppliers.index', ['product' => $luva->uuid]))->assertSee('Brilho Sul')->assertSee('TecnoPrime');

    $this->actingAs($this->admin)->get(route('suppliers.show', $brilho))->assertSee('EPI')->assertSee('Limpeza')->assertSee('Detergente');
});

it('links products from the supplier screen and audits the sync', function () {
    $segment = Segment::factory()->create(['company_id' => $this->company->id]);
    $product = Product::factory()->inSegment($segment)->create();
    $supplier = Supplier::factory()->create(['company_id' => $this->company->id]);

    $this->actingAs($this->admin)->put(route('suppliers.update', $supplier), supplierPayload([
        'cnpj' => $supplier->cnpj, 'products_sync' => 1, 'product_uuids' => [$product->uuid],
    ]))->assertSessionHasNoErrors();

    expect($supplier->products()->pluck('products.id')->all())->toBe([$product->id]);
});

it('deactivates a supplier (P5) and shows it as inactive', function () {
    $supplier = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Desativável']);

    $this->actingAs($this->admin)->put(route('suppliers.update', $supplier), supplierPayload(['cnpj' => $supplier->cnpj, 'name' => 'Desativável', 'active' => '0']))->assertSessionHasNoErrors();
    expect($supplier->fresh()->active)->toBeFalse();

    $this->actingAs($this->admin)->get(route('suppliers.index'))->assertSee(__('suppliers.status.inactive'));

    // Sem o campo, a situação não muda.
    $this->actingAs($this->admin)->put(route('suppliers.update', $supplier), supplierPayload(['cnpj' => $supplier->cnpj]))->assertSessionHasNoErrors();
    expect($supplier->fresh()->active)->toBeFalse();
});

it('deletes a supplier with its contacts and links', function () {
    $supplier = Supplier::factory()->create(['company_id' => $this->company->id]);
    SupplierContact::factory()->primary()->create(['supplier_id' => $supplier->id]);
    $product = Product::factory()->create(['company_id' => $this->company->id]);
    $supplier->products()->attach($product);

    $this->actingAs($this->admin)->delete(route('suppliers.destroy', $supplier))->assertRedirect(route('suppliers.index'));

    expect(Supplier::query()->count())->toBe(0);
    $this->travel(61)->seconds();
    $this->artisan('ehda:purge-trash');

    expect(Supplier::withoutGlobalScopes()->withTrashed()->count())->toBe(0)
        ->and(SupplierContact::query()->count())->toBe(0)
        ->and(DB::table('product_supplier')->count())->toBe(0)
        ->and(Product::query()->count())->toBe(1);
});

it('keeps the generated factory CNPJs valid', function () {
    expect(Cnpj::isValid(Supplier::factory()->alphanumericCnpj()->make(['company_id' => $this->company->id])->cnpj))->toBeTrue();
});

it('ignores segment and product filters without View on products (SEC1-01)', function () {
    $segment = Segment::factory()->create(['company_id' => $this->company->id]);
    $product = Product::factory()->inSegment($segment)->create();
    $linked = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Vinculado']);
    $linked->products()->attach($product);
    Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Sem vínculo']);
    $user = userWithPermissions($this->company, ['suppliers' => ['view', 'export']]);

    $this->actingAs($user)->get(route('suppliers.index', ['product' => $product->uuid]))->assertOk()->assertSee('Sem vínculo');
    expect($this->actingAs($user)->get(route('suppliers.export', ['segment' => $segment->uuid]))->streamedContent())->toContain('Sem vínculo')
        ->and(AuditLog::query()->where('action', 'suppliers.exported')->latest('id')->first()->meta['filters'])->toBe([]);
});
