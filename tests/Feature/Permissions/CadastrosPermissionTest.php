<?php

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\PermissionEffect;
use App\Models\Company;
use App\Models\Segment;
use App\Services\Permissions\PermissionManager;
use Illuminate\Support\Facades\Storage;

/*
| M1 — permissões por ação (ADR-0012, plano 5.3). Sem a ação → 403; com ela → passa.
*/

/**
 * Rota => [módulo, ação exigida, método, registro (null = sem parâmetro)].
 *
 * @return array<string, array{0: string, 1: string, 2: string, 3: ?string}>
 */
function m1RouteActions(): array
{
    return [
        'public-bodies.index' => ['public_bodies', 'view', 'GET', null],
        'public-bodies.export' => ['public_bodies', 'export', 'GET', null],
        'public-bodies.create' => ['public_bodies', 'create', 'GET', null],
        'public-bodies.store' => ['public_bodies', 'create', 'POST', null],
        'public-bodies.edit' => ['public_bodies', 'view', 'GET', 'publicBody'],
        'public-bodies.update' => ['public_bodies', 'update', 'PUT', 'publicBody'],
        'public-bodies.destroy' => ['public_bodies', 'delete', 'DELETE', 'publicBody'],
        'products.index' => ['products', 'view', 'GET', null],
        'products.export' => ['products', 'export', 'GET', null],
        'products.create' => ['products', 'create', 'GET', null],
        'products.store' => ['products', 'create', 'POST', null],
        'products.edit' => ['products', 'view', 'GET', 'product'],
        'products.update' => ['products', 'update', 'PUT', 'product'],
        'products.destroy' => ['products', 'delete', 'DELETE', 'product'],
        'segments.create' => ['products', 'create', 'GET', null],
        'segments.store' => ['products', 'create', 'POST', null],
        'segments.edit' => ['products', 'view', 'GET', 'segment'],
        'segments.update' => ['products', 'update', 'PUT', 'segment'],
        'segments.destroy' => ['products', 'delete', 'DELETE', 'emptySegment'],
        'suppliers.index' => ['suppliers', 'view', 'GET', null],
        'suppliers.export' => ['suppliers', 'export', 'GET', null],
        'suppliers.create' => ['suppliers', 'create', 'GET', null],
        'suppliers.store' => ['suppliers', 'create', 'POST', null],
        'suppliers.show' => ['suppliers', 'view', 'GET', 'supplier'],
        'suppliers.update' => ['suppliers', 'update', 'PUT', 'supplier'],
        'suppliers.destroy' => ['suppliers', 'delete', 'DELETE', 'supplier'],
        'documents.index' => ['documents', 'view', 'GET', null],
        'documents.export' => ['documents', 'export', 'GET', null],
        'documents.create' => ['documents', 'create', 'GET', null],
        'documents.store' => ['documents', 'create', 'POST', null],
        'documents.edit' => ['documents', 'view', 'GET', 'document'],
        'documents.download' => ['documents', 'view', 'GET', 'document'],
        'documents.update' => ['documents', 'update', 'PUT', 'document'],
        'documents.destroy' => ['documents', 'delete', 'DELETE', 'document'],
    ];
}

beforeEach(function () {
    Storage::fake('local');
    $this->company = Company::factory()->create();
    $this->records = cadastrosFor($this->company, 'Alfa');
    $this->records['emptySegment'] = Segment::factory()->create(['company_id' => $this->company->id, 'name' => 'Vazio']);
});

function m1Url(string $name, ?string $record, array $records): string
{
    return $record === null ? route($name) : route($name, $records[$record]);
}

it('answers 403 on every M1 route for a role without permissions', function (string $name) {
    [, , $method, $record] = m1RouteActions()[$name];
    $user = userWithPermissions($this->company, []);

    $this->actingAs($user)->call($method, m1Url($name, $record, $this->records))->assertForbidden();
})->with(fn () => array_keys(m1RouteActions()));

it('passes the authorization of each route with only its action granted', function (string $name) {
    [$module, $action, $method, $record] = m1RouteActions()[$name];
    $user = userWithPermissions($this->company, [$module => [$action]]);

    $response = $this->actingAs($user)->call($method, m1Url($name, $record, $this->records));

    expect($response->getStatusCode())->not->toBe(403)->not->toBe(404)->not->toBe(500);
})->with(fn () => array_keys(m1RouteActions()));

it('answers 403 with only View on write and export routes', function (string $name) {
    [$module, $action, $method, $record] = m1RouteActions()[$name];
    $user = userWithPermissions($this->company, [$module => ['view']]);

    $response = $this->actingAs($user)->call($method, m1Url($name, $record, $this->records));

    $action === 'view' ? expect($response->getStatusCode())->toBe(200) : $response->assertForbidden();
})->with(fn () => array_keys(m1RouteActions()));

it('applies individual deny and allow overrides', function () {
    $manager = app(PermissionManager::class);

    $denied = memberFor($this->company, 'manager');
    $manager->setOverride($denied, Module::Suppliers, PermissionAction::Delete, PermissionEffect::Deny);
    $this->actingAs($denied)->delete(route('suppliers.destroy', $this->records['supplier']))->assertForbidden();

    $allowed = memberFor($this->company, 'operator');
    $manager->setOverride($allowed, Module::PublicBodies, PermissionAction::Export, PermissionEffect::Allow);
    $this->actingAs($allowed)->get(route('public-bodies.export'))->assertOk();
});

it('lets the default Operator create and edit but not delete or export, and hides those buttons', function () {
    $operator = memberFor($this->company, 'operator');

    $this->actingAs($operator)->post(route('public-bodies.store'), ['name' => 'Órgão', 'buying_unit' => 'Compras', 'uasg' => '123123'])->assertRedirect(route('public-bodies.index'));
    $this->actingAs($operator)->put(route('public-bodies.update', $this->records['publicBody']), ['name' => 'Novo nome', 'buying_unit' => 'Compras', 'uasg' => '123124'])->assertRedirect();
    $this->actingAs($operator)->delete(route('public-bodies.destroy', $this->records['publicBody']))->assertForbidden();
    $this->actingAs($operator)->get(route('suppliers.export'))->assertForbidden();

    foreach (['public-bodies', 'products', 'suppliers', 'documents'] as $prefix) {
        $html = $this->actingAs($operator)->get(route("{$prefix}.index"))->assertOk()->getContent();

        expect($html)->not->toContain(route("{$prefix}.export"))
            ->and($html)->not->toContain('name="_method" value="DELETE"')
            ->and($html)->toContain(route("{$prefix}.create"));
    }
});

it('hides New, Delete, Export and Replace without the actions', function () {
    $viewer = userWithPermissions($this->company, ['public_bodies' => ['view'], 'products' => ['view'], 'suppliers' => ['view'], 'documents' => ['view']]);

    foreach (['public-bodies', 'products', 'suppliers', 'documents'] as $prefix) {
        $html = $this->actingAs($viewer)->get(route("{$prefix}.index"))->assertOk()->getContent();

        expect($html)->not->toContain(route("{$prefix}.create"))
            ->and($html)->not->toContain(route("{$prefix}.export"))
            ->and($html)->not->toContain('value="DELETE"')
            ->and($html)->not->toContain('Substituir');
    }

    expect($this->actingAs($viewer)->get(route('documents.index'))->getContent())->toContain(route('documents.download', $this->records['document']));
});

it('shows the supplier read-only without update (disabled fields, no save)', function () {
    $viewer = userWithPermissions($this->company, ['suppliers' => ['view']]);

    $html = $this->actingAs($viewer)->get(route('suppliers.show', $this->records['supplier']))->assertOk()->getContent();

    expect($html)->toContain('disabled')
        ->and($html)->not->toContain('Salvar alterações')
        ->and($html)->not->toContain(__('suppliers.contacts.add'))
        ->and($html)->toContain(__('suppliers.read_only'));
});

it('removes the menu item without View', function () {
    $user = userWithPermissions($this->company, ['suppliers' => ['view']]);
    $html = $this->actingAs($user)->get('/dashboard')->getContent();

    expect($html)->toContain('>Fornecedores<')
        ->and($html)->not->toContain('>Órgãos públicos<')
        ->and($html)->not->toContain('>Documentações<')
        ->and($html)->not->toContain('>Produtos e segmentos<');
});

it('needs products.update to link from the product screen, even with suppliers.update', function () {
    $user = userWithPermissions($this->company, ['products' => ['view'], 'suppliers' => ['view', 'update']]);
    $product = $this->records['product'];

    $this->actingAs($user)->put(route('products.update', $product), [
        'name' => $product->name, 'type' => 'product', 'segment' => $this->records['segment']->uuid,
        'suppliers_sync' => 1, 'supplier_uuids' => [],
    ])->assertForbidden();

    expect($product->suppliers()->count())->toBe(1);
});

it('needs suppliers.update to link from the supplier screen, even with products.update', function () {
    $user = userWithPermissions($this->company, ['suppliers' => ['view'], 'products' => ['view', 'update']]);

    $this->actingAs($user)->put(route('suppliers.update', $this->records['supplier']), [
        'name' => 'X', 'legal_name' => 'X Ltda', 'cnpj' => $this->records['supplier']->cnpj, 'products_sync' => 1,
    ])->assertForbidden();
});

it('ignores product links sent by a supplier editor who cannot see products', function () {
    $user = userWithPermissions($this->company, ['suppliers' => ['view', 'update']]);
    $supplier = $this->records['supplier'];

    $this->actingAs($user)->put(route('suppliers.update', $supplier), [
        'name' => $supplier->name, 'legal_name' => $supplier->legal_name, 'cnpj' => $supplier->cnpj,
        'products_sync' => 1, 'product_uuids' => [],
    ])->assertSessionHasNoErrors();

    expect($supplier->products()->count())->toBe(1);

    $html = $this->actingAs($user)->get(route('suppliers.show', $supplier))->getContent();
    expect($html)->not->toContain('product_uuids')->and($html)->not->toContain('Produto Alfa');
});

it('uses the products module for segments', function () {
    $user = userWithPermissions($this->company, ['products' => ['view', 'create']]);

    $this->actingAs($user)->post(route('segments.store'), ['name' => 'Novo segmento'])->assertRedirect();
    expect(Segment::withoutGlobalScopes()->where('name', 'Novo segmento')->exists())->toBeTrue();

    $other = userWithPermissions($this->company, ['suppliers' => ['view', 'create', 'update', 'delete']]);
    $this->actingAs($other)->post(route('segments.store'), ['name' => 'Outro'])->assertForbidden();
});
