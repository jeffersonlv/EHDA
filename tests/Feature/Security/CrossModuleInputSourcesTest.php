<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Product;
use App\Models\Segment;
use App\Models\Supplier;
use Illuminate\Testing\TestResponse;

/*
| R-01 (revisão do M1): chave que depende de "Ver" em outro módulo é ignorada em
| QUALQUER origem de entrada — query string, formulário e corpo JSON — e aplicada
| normalmente para quem tem a permissão.
*/

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->segment = Segment::factory()->create(['company_id' => $this->company->id, 'name' => 'Limpeza']);
    $this->product = Product::factory()->inSegment($this->segment)->create(['name' => 'Detergente']);
    $this->linked = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Vinculado']);
    $this->linked->products()->attach($this->product);
    $this->unlinked = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Sem vínculo']);
});

/**
 * Envia $data pela origem pedida: query string, formulário (corpo urlencoded) ou JSON.
 */
function sendThrough(string $source, string $method, string $uri, array $data): TestResponse
{
    return match ($source) {
        'query' => test()->call($method, $uri.'?'.http_build_query($data)),
        // Em GET o PHP não monta $_POST: o corpo urlencoded fica cru, como em produção.
        'form' => $method === 'GET'
            ? test()->call($method, $uri, [], [], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'], http_build_query($data))
            : test()->call($method, $uri, $data, [], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded']),
        'json' => test()->call($method, $uri, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'text/html'], json_encode($data)),
    };
}

function lastExportFilters(): array
{
    return AuditLog::query()->where('action', 'suppliers.exported')->latest('id')->firstOrFail()->meta['filters'];
}

// GET não lê corpo de formulário (só query/JSON), então nas listas o caso "form" só
// confirma que nada passa; com permissão, o filtro vale pela query e pelo JSON.

it('ignores supplier list and export filters from any input source without View on products', function (string $source, string $key) {
    $user = userWithPermissions($this->company, ['suppliers' => ['view', 'export']]);
    $uuid = $key === 'product' ? $this->product->uuid : $this->segment->uuid;
    $this->actingAs($user);

    sendThrough($source, 'GET', route('suppliers.index'), [$key => $uuid])->assertOk()->assertSee('Sem vínculo');

    expect(sendThrough($source, 'GET', route('suppliers.export'), [$key => $uuid])->streamedContent())->toContain('Sem vínculo')
        ->and(lastExportFilters())->toBe([]);
})->with(['query', 'form', 'json'])->with(['product', 'segment']);

it('applies supplier list and export filters from query and JSON with View on products', function (string $source, string $key) {
    $user = userWithPermissions($this->company, ['suppliers' => ['view', 'export'], 'products' => ['view']]);
    $uuid = $key === 'product' ? $this->product->uuid : $this->segment->uuid;
    $this->actingAs($user);

    sendThrough($source, 'GET', route('suppliers.index'), [$key => $uuid])->assertOk()->assertSee('Vinculado')->assertDontSee('Sem vínculo');

    expect(sendThrough($source, 'GET', route('suppliers.export'), [$key => $uuid])->streamedContent())->toContain('Vinculado')->not->toContain('Sem vínculo')
        ->and(lastExportFilters())->toBe([$key => $uuid]);
})->with(['query', 'json'])->with(['product', 'segment']);

it('ignores product links on the supplier form from any input source without View on products', function (string $source) {
    $user = userWithPermissions($this->company, ['suppliers' => ['view', 'create']]);

    $this->actingAs($user);
    sendThrough($source, 'POST', route('suppliers.store'), [
        'name' => 'Novo', 'legal_name' => 'Novo Ltda', 'cnpj' => '11.222.333/0001-81',
        'products_sync' => 1, 'product_uuids' => [$this->product->uuid],
    ])->assertSessionHasNoErrors();

    expect(Supplier::query()->where('name', 'Novo')->firstOrFail()->products()->count())->toBe(0);
})->with(['query', 'form', 'json']);

it('links products on the supplier form from any input source with View on products', function (string $source) {
    $user = userWithPermissions($this->company, ['suppliers' => ['view', 'create'], 'products' => ['view']]);

    $this->actingAs($user);
    sendThrough($source, 'POST', route('suppliers.store'), [
        'name' => 'Novo', 'legal_name' => 'Novo Ltda', 'cnpj' => '11.222.333/0001-81',
        'products_sync' => 1, 'product_uuids' => [$this->product->uuid],
    ])->assertSessionHasNoErrors();

    expect(Supplier::query()->where('name', 'Novo')->firstOrFail()->products()->pluck('name')->all())->toBe(['Detergente']);
})->with(['query', 'form', 'json']);

it('keeps existing product links when a supplier is updated without View on products', function (string $source) {
    $user = userWithPermissions($this->company, ['suppliers' => ['view', 'update']]);

    $this->actingAs($user);
    sendThrough($source, 'PUT', route('suppliers.update', $this->linked), [
        'name' => 'Vinculado', 'legal_name' => $this->linked->legal_name, 'cnpj' => $this->linked->cnpj,
        'products_sync' => 1, 'product_uuids' => [],
    ])->assertSessionHasNoErrors();

    expect($this->linked->products()->count())->toBe(1);
})->with(['query', 'form', 'json']);

it('ignores supplier links on the product form from any input source without View on suppliers', function (string $source) {
    $user = userWithPermissions($this->company, ['products' => ['view', 'create']]);

    $this->actingAs($user);
    sendThrough($source, 'POST', route('products.store'), [
        'name' => 'Sabão', 'type' => 'product', 'segment' => $this->segment->uuid,
        'suppliers_sync' => 1, 'supplier_uuids' => [$this->unlinked->uuid],
    ])->assertSessionHasNoErrors();

    expect(Product::query()->where('name', 'Sabão')->firstOrFail()->suppliers()->count())->toBe(0);
})->with(['query', 'form', 'json']);

it('links suppliers on the product form from any input source with View on suppliers', function (string $source) {
    $user = userWithPermissions($this->company, ['products' => ['view', 'create'], 'suppliers' => ['view']]);

    $this->actingAs($user);
    sendThrough($source, 'POST', route('products.store'), [
        'name' => 'Sabão', 'type' => 'product', 'segment' => $this->segment->uuid,
        'suppliers_sync' => 1, 'supplier_uuids' => [$this->unlinked->uuid],
    ])->assertSessionHasNoErrors();

    expect(Product::query()->where('name', 'Sabão')->firstOrFail()->suppliers()->pluck('name')->all())->toBe(['Sem vínculo']);
})->with(['query', 'form', 'json']);
