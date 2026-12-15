<?php

use App\Models\Company;
use App\Models\Document;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Segment;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Models\Tender;
use App\Services\Documents\DocumentStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/*
| M1 — isolamento A × B (ADR-0003, plano 5.1) em TODAS as rotas dos cadastros.
*/

const M1_ROUTE_PREFIXES = ['public-bodies.', 'segments.', 'products.', 'suppliers.', 'documents.'];

/**
 * Inventário: rota => [método, registro do parâmetro (null = sem parâmetro)].
 *
 * @return array<string, array{0: string, 1: ?string, 2?: ?string}>
 */
/**
 * URL de uma rota da inventário: [pai (se houver), parâmetro (se houver)] na ordem da rota.
 *
 * @param  array{0: string, 1: ?string, 2?: ?string}  $spec
 * @param  array<string, Model>  $records
 */
function m1CatalogUrl(string $name, array $spec, array $records): string
{
    $args = [];

    if (($spec[2] ?? null) !== null) {
        $args[] = $records[$spec[2]];
    }

    if (($spec[1] ?? null) !== null) {
        $args[] = $records[$spec[1]];
    }

    return route($name, $args);
}

function m1RouteInventory(): array
{
    return [
        'public-bodies.index' => ['GET', null],
        'public-bodies.export' => ['GET', null],
        'public-bodies.create' => ['GET', null],
        'public-bodies.store' => ['POST', null],
        'public-bodies.edit' => ['GET', 'publicBody'],
        'public-bodies.update' => ['PUT', 'publicBody'],
        'public-bodies.destroy' => ['DELETE', 'publicBody'],
        'public-bodies.restore' => ['POST', 'publicBody'],
        'products.index' => ['GET', null],
        'products.export' => ['GET', null],
        'products.create' => ['GET', null],
        'products.store' => ['POST', null],
        'products.edit' => ['GET', 'product'],
        'products.update' => ['PUT', 'product'],
        'products.destroy' => ['DELETE', 'product'],
        'products.restore' => ['POST', 'product'],
        'segments.create' => ['GET', null],
        'segments.store' => ['POST', null],
        'segments.edit' => ['GET', 'segment'],
        'segments.update' => ['PUT', 'segment'],
        'segments.destroy' => ['DELETE', 'segment'],
        'suppliers.index' => ['GET', null],
        'suppliers.export' => ['GET', null],
        'suppliers.create' => ['GET', null],
        'suppliers.store' => ['POST', null],
        'suppliers.show' => ['GET', 'supplier'],
        'suppliers.update' => ['PUT', 'supplier'],
        'suppliers.destroy' => ['DELETE', 'supplier'],
        'suppliers.restore' => ['POST', 'supplier'],
        // Catálogo: rotas aninhadas em {supplier}; o terceiro item é o pai.
        'suppliers.catalog.store' => ['POST', null, 'supplier'],
        'suppliers.catalog.download' => ['GET', 'catalogItem', 'supplier'],
        'suppliers.catalog.view' => ['GET', 'catalogItem', 'supplier'],
        'suppliers.catalog.destroy' => ['DELETE', 'catalogItem', 'supplier'],
        'documents.index' => ['GET', null],
        'documents.export' => ['GET', null],
        'documents.create' => ['GET', null],
        'documents.store' => ['POST', null],
        'documents.edit' => ['GET', 'document'],
        'documents.download' => ['GET', 'document'],
        'documents.update' => ['PUT', 'document'],
        'documents.destroy' => ['DELETE', 'document'],
        'documents.restore' => ['POST', 'document'],
    ];
}

function bodyOf($response): string
{
    return $response->baseResponse instanceof StreamedResponse ? (string) $response->streamedContent() : (string) $response->getContent();
}

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');

    $this->companyA = Company::factory()->create(['name' => 'Alvorada Comércio']);
    $this->companyB = Company::factory()->create(['name' => 'Boa Vista Suprimentos']);
    $this->a = cadastrosFor($this->companyA, 'Alfa');
    $this->b = cadastrosFor($this->companyB, 'Bravo');
    $this->a['catalogItem'] = catalogLinkFor($this->companyA, $this->a['supplier']);
    $this->b['catalogItem'] = catalogLinkFor($this->companyB, $this->b['supplier']);
    $this->adminA = companyAdminFor($this->companyA);
});

it('lists every M1 route in the isolation inventory (a new route without a test fails here)', function () {
    $names = collect(Route::getRoutes()->getRoutes())
        ->map(fn ($route) => $route->getName())
        ->filter(fn (?string $name) => $name !== null && Str::startsWith($name, M1_ROUTE_PREFIXES))
        ->sort()->values()->all();

    expect($names)->toBe(collect(array_keys(m1RouteInventory()))->sort()->values()->all());
});

it('answers 404 for a record of company B on every parameterized route and keeps it intact', function (string $name) {
    $spec = m1RouteInventory()[$name];
    [$method, $param] = $spec;
    $recordB = $this->b[$param];

    $this->actingAs($this->adminA)->call($method, m1CatalogUrl($name, $spec, $this->b), ['name' => 'Invadido'])->assertNotFound();

    $fresh = $recordB::withoutGlobalScopes()->findOrFail($recordB->id);
    expect($fresh->name)->toBe($recordB->name);

    if ($recordB instanceof Document) {
        Storage::disk('local')->assertExists($recordB->path);
    }
})->with(fn () => collect(m1RouteInventory())->filter(fn ($r) => $r[1] !== null)->keys()->all());

it('answers 404 to the platform admin on every M1 route', function (string $name) {
    $spec = m1RouteInventory()[$name];

    $this->actingAs(platformAdmin())->call($spec[0], m1CatalogUrl($name, $spec, $this->a), ['name' => 'X'])->assertNotFound();
})->with(fn () => array_keys(m1RouteInventory()));

it('never shows company B data in the lists and exports of company A, with search and filters', function () {
    $needles = ['Bravo', $this->b['supplier']->cnpj, $this->b['supplier']->formattedCnpj(), $this->b['supplier']->uuid];
    $uris = [];

    foreach (['public-bodies', 'products', 'suppliers', 'documents'] as $prefix) {
        $uris[] = route("{$prefix}.index");
        $uris[] = route("{$prefix}.export");
        $uris[] = route("{$prefix}.index", ['q' => 'Bravo']);
        $uris[] = route("{$prefix}.export", ['q' => 'Bravo']);
    }
    $uris[] = route('products.index', ['segment' => $this->b['segment']->uuid]);
    $uris[] = route('products.export', ['segment' => $this->b['segment']->uuid]);
    $uris[] = route('suppliers.index', ['segment' => $this->b['segment']->uuid]);
    $uris[] = route('suppliers.index', ['product' => $this->b['product']->uuid]);
    $uris[] = route('suppliers.export', ['product' => $this->b['product']->uuid]);
    $uris[] = route('products.create');
    $uris[] = route('suppliers.create');
    $uris[] = route('suppliers.show', $this->a['supplier']);
    $uris[] = route('products.edit', $this->a['product']);

    foreach ($uris as $uri) {
        $response = $this->actingAs($this->adminA)->get($uri)->assertOk();
        $content = bodyOf($response);

        foreach ($needles as $needle) {
            expect($content)->not->toContain($needle, $uri);
        }
    }

    // Filtro com UUID da B: lista vazia, sem erro.
    $this->actingAs($this->adminA)->get(route('suppliers.index', ['segment' => $this->b['segment']->uuid]))
        ->assertOk()->assertDontSee('Fornecedor Alfa');
});

it('rejects UUIDs of company B in segment, supplier_uuids, product_uuids and contacts uuid', function () {
    $this->actingAs($this->adminA)->post(route('products.store'), [
        'name' => 'Novo', 'type' => 'product', 'segment' => $this->b['segment']->uuid,
    ])->assertSessionHasErrors('segment');

    $this->actingAs($this->adminA)->put(route('products.update', $this->a['product']), [
        'name' => 'Produto Alfa', 'type' => 'product', 'segment' => $this->a['segment']->uuid,
        'suppliers_sync' => 1, 'supplier_uuids' => [$this->b['supplier']->uuid],
    ])->assertSessionHasErrors('supplier_uuids.0');

    $this->actingAs($this->adminA)->put(route('suppliers.update', $this->a['supplier']), [
        'name' => 'Fornecedor Alfa', 'legal_name' => 'Razão Alfa Ltda', 'cnpj' => $this->a['supplier']->cnpj,
        'products_sync' => 1, 'product_uuids' => [$this->b['product']->uuid],
    ])->assertSessionHasErrors('product_uuids.0');

    $this->actingAs($this->adminA)->put(route('suppliers.update', $this->a['supplier']), [
        'name' => 'Fornecedor Alfa', 'legal_name' => 'Razão Alfa Ltda', 'cnpj' => $this->a['supplier']->cnpj,
        'contacts' => [['uuid' => $this->b['contact']->uuid, 'name' => 'Sequestro', 'email' => 'x@y.com']],
    ])->assertSessionHasErrors('contacts.0.uuid');

    expect(SupplierContact::withoutGlobalScopes()->find($this->b['contact']->id)->name)->toBe('Contato Bravo');

    $cross = DB::table('product_supplier')
        ->join('products', 'products.id', '=', 'product_supplier.product_id')
        ->join('suppliers', 'suppliers.id', '=', 'product_supplier.supplier_id')
        ->whereColumn('products.company_id', '!=', 'suppliers.company_id')
        ->count();
    expect($cross)->toBe(0);
});

it('ignores company_id sent in the body', function () {
    $this->actingAs($this->adminA)->post(route('public-bodies.store'), [
        'name' => 'Órgão novo', 'company_id' => $this->companyB->id,
    ])->assertRedirect();

    expect(PublicBody::withoutGlobalScopes()->where('name', 'Órgão novo')->value('company_id'))->toBe($this->companyA->id);
});

it('allows the same CNPJ in different companies but not twice in the same company', function () {

    $this->actingAs($this->adminA)->post(route('suppliers.store'), [
        'name' => 'Mesmo CNPJ', 'legal_name' => 'Mesmo CNPJ Ltda', 'cnpj' => $this->b['supplier']->formattedCnpj(),
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->adminA)->post(route('suppliers.store'), [
        'name' => 'Mesmo CNPJ 2', 'legal_name' => 'Mesmo CNPJ 2 Ltda', 'cnpj' => $this->b['supplier']->cnpj,
    ])->assertSessionHasErrors('cnpj');
});

it('stores uploads under the company folder with a UUID name and nothing public', function () {
    $this->actingAs($this->adminA)->post(route('documents.store'), [
        'name' => 'Certidão', 'type' => 'tax_certificate', 'file' => fakePdf('minha certidão.pdf'),
    ])->assertRedirect(route('documents.index'));

    $document = Document::query()->where('name', 'Certidão')->firstOrFail();

    expect($document->path)->toMatch('#^companies/'.$this->companyA->uuid.'/documents/[0-9a-f-]{36}\.pdf$#')
        ->and($document->original_name)->toBe('minha certidão.pdf');
    Storage::disk('local')->assertExists($document->path);
    expect(Storage::disk('public')->allFiles())->toBe([])
        ->and(glob(public_path('**/*.pdf')) ?: [])->toBe([]);
});

it('refuses to serve a document whose stored path was tampered with', function (string $path) {
    $document = $this->a['document'];
    $original = $document->path;
    Storage::disk('local')->put('companies/'.$this->companyB->uuid.'/documents/'.basename($this->b['document']->path), 'x');
    DB::table('documents')->where('id', $document->id)->update(['path' => str_replace('{B}', $this->companyB->uuid, str_replace('{A}', $this->companyA->uuid, $path))]);

    $this->actingAs($this->adminA)->get(route('documents.download', $document))->assertNotFound();

    expect(app(DocumentStorage::class)->insideCompanyFolder($original, $this->companyA))->toBeTrue();
})->with([
    'other company' => ['companies/{B}/documents/'.'11111111-1111-4111-8111-111111111111.pdf'],
    'dot dot' => ['companies/{A}/documents/../../{B}/documents/x.pdf'],
    'subfolder' => ['companies/{A}/documents/sub/11111111-1111-4111-8111-111111111111.pdf'],
    'missing file' => ['companies/{A}/documents/22222222-2222-4222-8222-222222222222.pdf'],
]);

it('resolves only general documents in the M1 routes', function () {
    // M2: tender_id tem FK; um edital real da empresa A torna o documento "específico".
    $tender = Tender::factory()->forPublicBody($this->a['publicBody'])->create();
    DB::table('documents')->where('id', $this->a['document']->id)->update(['tender_id' => $tender->id]);

    $this->actingAs($this->adminA)->get(route('documents.edit', $this->a['document']))->assertNotFound();
});

it('throws NotFound from DocumentStorage::download for a path outside the company folder', function () {
    $this->actingAs($this->adminA);
    $document = Document::query()->findOrFail($this->a['document']->id);
    $document->path = 'companies/'.$this->companyB->uuid.'/documents/'.basename($this->b['document']->path);

    expect(fn () => app(DocumentStorage::class)->download($document))->toThrow(NotFoundHttpException::class);
});

it('keeps models of the two companies apart in queries', function () {
    $this->actingAs($this->adminA);

    foreach ([PublicBody::class, Segment::class, Product::class, Supplier::class, SupplierContact::class, Document::class] as $class) {
        expect($class::query()->pluck('company_id')->unique()->all())->toBe([$this->companyA->id], $class);
    }
});
