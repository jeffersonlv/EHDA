<?php

use App\Models\Company;
use App\Models\Document;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Tender;
use App\Models\TenderItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/*
| M2 — isolamento A × B (ADR-0003, plano 5.1) em TODAS as rotas de editais.
*/

/**
 * Rota => [método, precisa de documento específico?, precisa de geral anexado?].
 *
 * @return array<string, array{0: string, 1: bool, 2: bool}>
 */
function m2RouteInventory(): array
{
    return [
        'tenders.index' => ['GET', false, false],
        'tenders.export' => ['GET', false, false],
        'tenders.create' => ['GET', false, false],
        'tenders.store' => ['POST', false, false],
        'tenders.show' => ['GET', false, false],
        'tenders.calendar' => ['GET', false, false],
        'tenders.edit' => ['GET', false, false],
        'tenders.update' => ['PUT', false, false],
        'tenders.destroy' => ['DELETE', false, false],
        'tenders.clarifications' => ['GET', false, false],
        'tenders.documents.index' => ['GET', false, false],
        'tenders.documents.store' => ['POST', false, false],
        'tenders.documents.attach' => ['POST', false, false],
        'tenders.documents.detach' => ['DELETE', false, true],
        'tenders.documents.destroy' => ['DELETE', true, false],
        'tenders.documents.download' => ['GET', true, false],
    ];
}

/**
 * @return array{tender: Tender, publicBody: PublicBody, product: Product, item: TenderItem, general: Document, specific: Document}
 */
function tenderWorld(Company $company, string $label): array
{
    $publicBody = PublicBody::factory()->create(['company_id' => $company->id, 'name' => "Órgão {$label}"]);
    $product = Product::factory()->create(['company_id' => $company->id, 'name' => "Produto {$label}"]);
    $tender = Tender::factory()->forPublicBody($publicBody)->create(['number' => "PE {$label}/2026", 'object' => "Objeto {$label}"]);
    $item = TenderItem::factory()->forTender($tender)->create(['number' => 1, 'product_id' => $product->id]);
    $general = Document::factory()->create(['company_id' => $company->id, 'name' => "Geral {$label}"]);
    $specific = Document::factory()->create(['company_id' => $company->id, 'name' => "Específico {$label}", 'tender_id' => $tender->id]);
    $tender->generalDocuments()->attach($general->id, ['company_id' => $company->id]);

    return compact('tender', 'publicBody', 'product', 'item', 'general', 'specific');
}

function m2Url(string $name, array $world): string
{
    return match (true) {
        in_array($name, ['tenders.index', 'tenders.export', 'tenders.create', 'tenders.store'], true) => route($name),
        $name === 'tenders.documents.detach' => route($name, [$world['tender'], $world['general']]),
        in_array($name, ['tenders.documents.destroy', 'tenders.documents.download'], true) => route($name, [$world['tender'], $world['specific']]),
        default => route($name, $world['tender']),
    };
}

beforeEach(function () {
    Storage::fake('local');
    $this->companyA = Company::factory()->create(['name' => 'Alvorada Comércio']);
    $this->companyB = Company::factory()->create(['name' => 'Boa Vista Suprimentos']);
    $this->a = tenderWorld($this->companyA, 'Alfa');
    $this->b = tenderWorld($this->companyB, 'Bravo');
    $this->adminA = companyAdminFor($this->companyA);
});

it('lists every tenders.* route in the isolation inventory', function () {
    $names = collect(Route::getRoutes()->getRoutes())->map->getName()
        // As rotas do M5a/M5b (resultado, pós-venda, empenho, compra) têm inventário próprio em PostSaleIsolationTest.
        ->filter(fn (?string $n) => $n !== null && str_starts_with($n, 'tenders.') && ! preg_match('/^tenders\\.(results|post-sale|commitment-notes|purchases|invoices)\\./', $n))->sort()->values()->all();

    expect($names)->toBe(collect(array_keys(m2RouteInventory()))->sort()->values()->all());
});

it('answers 404 for a tender of company B on every parameterized route and keeps it intact', function (string $name) {
    [$method] = m2RouteInventory()[$name];

    $this->actingAs($this->adminA)->call($method, m2Url($name, $this->b), [
        'number' => 'Invadido', 'document_uuids' => [$this->a['general']->uuid], 'type' => 'notice',
    ])->assertNotFound();

    expect(Tender::withoutGlobalScopes()->find($this->b['tender']->id)->number)->toBe('PE Bravo/2026')
        ->and(Document::withoutGlobalScopes()->find($this->b['specific']->id))->not->toBeNull()
        ->and(DB::table('document_tender')->where('tender_id', $this->b['tender']->id)->count())->toBe(1);
    Storage::disk('local')->assertExists($this->b['specific']->path);
})->with(fn () => collect(m2RouteInventory())->keys()->reject(fn ($n) => in_array($n, ['tenders.index', 'tenders.export', 'tenders.create', 'tenders.store'], true))->values()->all());

it('scopes nested documents to their tender inside the same company', function () {
    $other = tenderWorld($this->companyA, 'Alfa2');

    // Específico do edital X pela URL do edital Y.
    $this->actingAs($this->adminA)->get(route('tenders.documents.download', [$this->a['tender'], $other['specific']]))->assertNotFound();
    $this->actingAs($this->adminA)->delete(route('tenders.documents.destroy', [$this->a['tender'], $other['specific']]))->assertNotFound();
    // Geral não anexado a este edital.
    $this->actingAs($this->adminA)->delete(route('tenders.documents.detach', [$this->a['tender'], $other['general']]))->assertNotFound();
    // Geral pela rota de download de específico.
    $this->actingAs($this->adminA)->get(route('tenders.documents.download', [$this->a['tender'], $this->a['general']]))->assertNotFound();
    // Específico pela rota de geral.
    $this->actingAs($this->adminA)->delete(route('tenders.documents.detach', [$this->a['tender'], $this->a['specific']]))->assertNotFound();
    // Específico não abre pela rota do M1.
    $this->actingAs($this->adminA)->get(route('documents.download', $this->a['specific']))->assertNotFound();

    expect(Document::withoutGlobalScopes()->whereKey([$other['specific']->id, $this->a['specific']->id])->count())->toBe(2);
});

it('rejects UUIDs of company B in the forms and never links records across companies', function () {
    $base = ['public_body' => $this->a['publicBody']->uuid, 'number' => 'PE Novo', 'session_date' => now()->addDays(5)->format('Y-m-d'), 'session_time' => '09:00'];
    $row = ['number' => 1, 'product' => $this->a['product']->uuid, 'quantity' => '1'];

    $this->actingAs($this->adminA)->post(route('tenders.store'), ['public_body' => $this->b['publicBody']->uuid, 'items' => [$row]] + $base)->assertSessionHasErrors('public_body');
    $this->actingAs($this->adminA)->post(route('tenders.store'), $base + ['items' => [['product' => $this->b['product']->uuid] + $row]])->assertSessionHasErrors('items.0.product');
    $this->actingAs($this->adminA)->put(route('tenders.update', $this->a['tender']), $base + ['items' => [['uuid' => $this->b['item']->uuid] + $row]])->assertSessionHasErrors('items.0.uuid');
    $this->actingAs($this->adminA)->post(route('tenders.documents.attach', $this->a['tender']), ['document_uuids' => [$this->b['general']->uuid]])->assertSessionHasErrors('document_uuids');
    // Documento específico (mesmo da própria empresa) não pode ser anexado como geral.
    $this->actingAs($this->adminA)->post(route('tenders.documents.attach', $this->a['tender']), ['document_uuids' => [$this->a['specific']->uuid]])->assertSessionHasErrors('document_uuids');

    expect(TenderItem::withoutGlobalScopes()->find($this->b['item']->id)->tender_id)->toBe($this->b['tender']->id)
        ->and(Tender::withoutGlobalScopes()->where('number', 'PE Novo')->count())->toBe(0);

    $crossPivot = DB::table('document_tender')
        ->join('documents', 'documents.id', '=', 'document_tender.document_id')
        ->join('tenders', 'tenders.id', '=', 'document_tender.tender_id')
        ->where(fn ($q) => $q->whereColumn('documents.company_id', '!=', 'tenders.company_id')->orWhereColumn('document_tender.company_id', '!=', 'tenders.company_id'))
        ->count();
    $crossItems = DB::table('tender_items')
        ->join('products', 'products.id', '=', 'tender_items.product_id')
        ->join('tenders', 'tenders.id', '=', 'tender_items.tender_id')
        ->where(fn ($q) => $q->whereColumn('products.company_id', '!=', 'tenders.company_id')->orWhereColumn('tender_items.company_id', '!=', 'tenders.company_id'))
        ->count();
    expect($crossPivot)->toBe(0)->and($crossItems)->toBe(0);
});

it('never shows company B in lists, counters, menu and export of company A (with search and filters)', function () {
    tenderFor($this->companyB, 1, ['number' => 'PE Pendente B', 'session_at' => now()->subDay(), 'status' => 'pending', 'status_pending' => true]);
    $needles = ['Bravo', '222222', $this->b['tender']->uuid, 'Pendente B'];
    $uris = [
        route('tenders.index'), route('tenders.index', ['q' => 'Brav']), route('tenders.index', ['public_body' => $this->b['publicBody']->uuid]),
        route('tenders.export'), route('tenders.export', ['q' => '22222']), route('tenders.export', ['public_body' => $this->b['publicBody']->uuid]),
        route('tenders.create'), route('tenders.show', $this->a['tender']), route('tenders.edit', $this->a['tender']), route('tenders.calendar', $this->a['tender']),
        route('tenders.documents.index', $this->a['tender']), route('tenders.clarifications', $this->a['tender']), route('dashboard'),
    ];

    foreach ($uris as $uri) {
        $response = $this->actingAs($this->adminA)->get($uri)->assertOk();
        $content = $response->baseResponse instanceof StreamedResponse ? $response->streamedContent() : $response->getContent();

        foreach ($needles as $needle) {
            expect($content)->not->toContain($needle, $uri);
        }
    }

    $this->actingAs($this->adminA)->get(route('tenders.index'))->assertDontSee('nav-badge', false);
    $this->actingAs($this->adminA)->get(route('tenders.index', ['public_body' => $this->b['publicBody']->uuid]))->assertDontSee('PE Alfa/2026');
});

it('ignores company_id, status, status_pending, created_by and result sent in the body', function () {
    $this->actingAs($this->adminA)->post(route('tenders.store'), tenderPayload($this->a['publicBody'], [
        ['number' => 1, 'product' => $this->a['product']->uuid, 'quantity' => '1'],
    ], ['number' => 'PE Corpo', 'result' => 'won', 'position' => 1, 'company_id' => $this->companyB->id, 'status' => 'won', 'status_pending' => 1, 'created_by' => 999]));

    $tender = Tender::withoutGlobalScopes()->where('number', 'PE Corpo')->sole();
    expect($tender->company_id)->toBe($this->companyA->id)
        ->and($tender->status->value)->toBe('scheduled')
        ->and($tender->status_pending)->toBeFalse()
        ->and($tender->created_by)->toBe($this->adminA->id)
        ->and(TenderItem::withoutGlobalScopes()->where('tender_id', $tender->id)->sole()->result->value)->toBe('pending');
});

it('allows the same number and the same UASG in companies A and B', function () {
    $sameBody = PublicBody::factory()->create(['company_id' => $this->companyA->id]);

    $this->actingAs($this->adminA)->post(route('tenders.store'), tenderPayload($sameBody, [$this->a['product']], ['number' => 'PE Bravo/2026']))
        ->assertSessionHasNoErrors();
});

it('answers 404 to the platform admin on every tenders route', function (string $name) {
    [$method] = m2RouteInventory()[$name];

    $this->actingAs(platformAdmin())->call($method, m2Url($name, $this->a))->assertNotFound();
})->with(fn () => array_keys(m2RouteInventory()));

it('stores the specific file under the company folder with tender_id of company A', function () {
    $this->actingAs($this->adminA)->post(route('tenders.documents.store', $this->a['tender']), ['file' => fakePdf('edital.pdf'), 'type' => 'notice'])
        ->assertSessionHasNoErrors();

    $document = Document::withoutGlobalScopes()->where('original_name', 'edital.pdf')->sole();
    expect($document->tender_id)->toBe($this->a['tender']->id)
        ->and($document->company_id)->toBe($this->companyA->id)
        ->and($document->path)->toMatch('#^companies/'.$this->companyA->uuid.'/documents/[0-9a-f-]{36}\.pdf$#');
    Storage::disk('local')->assertExists($document->path);
});
