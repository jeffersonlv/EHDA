<?php

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\PermissionEffect;
use App\Models\Company;
use App\Models\Document;
use App\Models\Product;
use App\Models\Segment;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Models\User;
use App\Services\Permissions\PermissionManager;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/*
| QA (M1): permissões por ação (ADR-0012) e o efeito de "Negar Ver" (X4 do M0)
| em todas as rotas do módulo, no menu e nos dados de um módulo mostrados em outro.
*/

const M1QA_MODULE_PREFIXES = [
    'public_bodies' => ['public-bodies.'],
    'products' => ['products.', 'segments.'],
    'suppliers' => ['suppliers.'],
    'documents' => ['documents.'],
];

beforeEach(function () {
    Storage::fake('local');
    $this->company = Company::factory()->create();
    $this->r = cadastrosFor($this->company, 'Alfa');
    $this->r['emptySegment'] = Segment::factory()->create(['company_id' => $this->company->id, 'name' => 'Vazio']);
    $this->r['catalogItem'] = catalogLinkFor($this->company, $this->r['supplier']);
});

function m1qaDenyView(Company $company, Module $module): User
{
    // Gestor tem tudo em todos os módulos; o ajuste individual nega só o Ver.
    $user = memberFor($company, 'manager');
    app(PermissionManager::class)->setOverride($user, $module, PermissionAction::View, PermissionEffect::Deny);

    return $user;
}

/**
 * URL de cada rota do módulo, preenchendo parâmetros com os registros da empresa.
 *
 * @return list<array{0: string, 1: string, 2: string}> [nome, método, url]
 */
function m1qaModuleRoutes(string $module, array $records): array
{
    $byParam = [
        'publicBody' => $records['publicBody'], 'product' => $records['product'], 'segment' => $records['emptySegment'],
        'supplier' => $records['supplier'], 'document' => $records['document'], 'item' => $records['catalogItem'],
    ];
    $out = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        $name = (string) $route->getName();

        if (! Str::startsWith($name, M1QA_MODULE_PREFIXES[$module])) {
            continue;
        }

        $params = collect($route->parameterNames())->mapWithKeys(fn ($p) => [$p => $byParam[$p]])->all();
        $method = collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->first();
        $out[] = [$name, $method, route($name, $params)];
    }

    return $out;
}

it('closes every route of the module with "Deny View", even when the role allows all the other actions', function (string $module) {
    $user = m1qaDenyView($this->company, Module::from($module));
    $routes = m1qaModuleRoutes($module, $this->r);

    expect(count($routes))->toBeGreaterThanOrEqual(7);

    foreach ($routes as [$name, $method, $url]) {
        $status = $this->actingAs($user)->call($method, $url, ['name' => 'X'])->getStatusCode();
        expect($status)->toBe(403, "{$method} {$name}");
    }

    // Nada mudou.
    expect($this->r['publicBody']->fresh())->not->toBeNull()
        ->and($this->r['supplier']->fresh()->name)->toBe('Fornecedor Alfa')
        ->and($this->r['document']->fresh())->not->toBeNull();
})->with(array_keys(M1QA_MODULE_PREFIXES));

it('hides the menu item and the document counter with "Deny View" on documents', function () {
    Document::factory()->expired()->create(['company_id' => $this->company->id]);

    $allowed = memberFor($this->company, 'manager');
    $this->actingAs($allowed)->get(route('dashboard'))->assertSee('nav-badge', false)->assertSee(route('documents.index'), false);

    $denied = m1qaDenyView($this->company, Module::Documents);
    $this->actingAs($denied)->get(route('dashboard'))->assertOk()
        ->assertDontSee('nav-badge', false)
        ->assertDontSee(route('documents.index'), false);
});

it('hides the product filters and ignores product links on the supplier screens with "Deny View" on products', function () {
    $user = m1qaDenyView($this->company, Module::Products);
    $supplier = $this->r['supplier'];

    $this->actingAs($user)->get(route('suppliers.index'))->assertOk()
        ->assertDontSee('name="product"', false)
        ->assertDontSee('name="segment"', false);
    $this->actingAs($user)->get(route('suppliers.show', $supplier))->assertOk()
        ->assertDontSee('name="product_uuids[]"', false)
        ->assertDontSee('Produto Alfa');

    $other = Product::factory()->inSegment($this->r['segment'])->create(['name' => 'Outro']);

    $this->actingAs($user)->put(route('suppliers.update', $supplier), [
        'name' => 'Fornecedor Alfa', 'legal_name' => $supplier->legal_name, 'cnpj' => $supplier->cnpj,
        'products_sync' => 1, 'product_uuids' => [$other->uuid],
    ])->assertRedirect();

    expect($supplier->products()->pluck('name')->all())->toBe(['Produto Alfa']);
});

it('ignores supplier links sent when creating a product by a user who cannot see suppliers', function () {
    $user = userWithPermissions($this->company, ['products' => ['create']]);

    $this->actingAs($user)->post(route('products.store'), [
        'name' => 'Novo', 'type' => 'product', 'segment' => $this->r['segment']->uuid,
        'suppliers_sync' => 1, 'supplier_uuids' => [$this->r['supplier']->uuid],
    ])->assertRedirect();

    expect(Product::query()->where('name', 'Novo')->firstOrFail()->suppliers()->count())->toBe(0);
});

it('keeps contacts untouched when a view-only user forces a PUT', function () {
    $user = userWithPermissions($this->company, ['suppliers' => ['view']]);
    $supplier = $this->r['supplier'];

    $this->actingAs($user)->get(route('suppliers.show', $supplier))->assertOk()
        ->assertDontSee('form="supplier-form" class="btn btn-primary', false);

    $this->actingAs($user)->put(route('suppliers.update', $supplier), [
        'name' => 'Trocado', 'legal_name' => 'X', 'cnpj' => $supplier->cnpj, 'contacts_sync' => 1,
    ])->assertForbidden();

    expect(SupplierContact::query()->where('supplier_id', $supplier->id)->count())->toBe(1)
        ->and($supplier->fresh()->name)->toBe('Fornecedor Alfa');
});

it('blocks deactivating a supplier without update and creating one already inactive', function () {
    $creator = userWithPermissions($this->company, ['suppliers' => ['create']]);

    $this->actingAs($creator)->post(route('suppliers.store'), [
        'name' => 'Novo', 'legal_name' => 'Novo Ltda', 'cnpj' => '11.222.333/0001-81', 'active' => 0,
    ])->assertRedirect();

    expect(Supplier::query()->where('name', 'Novo')->firstOrFail()->active)->toBeTrue();
});

it('lets an individual Deny Delete override the Admin-like Manager on every destroy route', function () {
    $user = memberFor($this->company, 'manager');

    foreach ([Module::PublicBodies, Module::Products, Module::Suppliers, Module::Documents] as $module) {
        app(PermissionManager::class)->setOverride($user, $module, PermissionAction::Delete, PermissionEffect::Deny);
    }

    foreach ([
        route('public-bodies.destroy', $this->r['publicBody']), route('products.destroy', $this->r['product']),
        route('segments.destroy', $this->r['emptySegment']), route('suppliers.destroy', $this->r['supplier']),
        route('documents.destroy', $this->r['document']),
    ] as $url) {
        $this->actingAs($user)->delete($url)->assertForbidden();
    }

    expect(Segment::query()->count())->toBe(2);
});

// --- Dados de um módulo mostrados em outro sem "Ver" nele (QA1-01) ---

it('does not show supplier names on the product list to a user who cannot see suppliers', function () {
    $user = userWithPermissions($this->company, ['products' => ['view']]);

    $this->actingAs($user)->get(route('products.index'))->assertOk()->assertDontSee('Fornecedor Alfa');
});

it('does not export supplier names in the products CSV to a user who cannot see suppliers', function () {
    $user = userWithPermissions($this->company, ['products' => ['export']]);

    $csv = $this->actingAs($user)->get(route('products.export'))->assertOk()->streamedContent();
    expect($csv)->not->toContain('Fornecedor Alfa');
});

it('does not export product names in the suppliers CSV to a user who cannot see products (Y8)', function () {
    $user = userWithPermissions($this->company, ['suppliers' => ['export']]);

    $csv = $this->actingAs($user)->get(route('suppliers.export'))->assertOk()->streamedContent();
    expect($csv)->not->toContain('Produto Alfa');
});

it('does not show the supplier list of a product on its form to a user who cannot see suppliers', function () {
    $user = userWithPermissions($this->company, ['products' => ['view', 'update']]);

    $this->actingAs($user)->get(route('products.edit', $this->r['product']))->assertOk()->assertDontSee('Fornecedor Alfa');
});
