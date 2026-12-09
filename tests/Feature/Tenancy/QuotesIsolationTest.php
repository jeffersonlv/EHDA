<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Support\NavigationBadges;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/*
| M3 — isolamento A × B (ADR-0003, plano 5.1) em TODAS as rotas de orçamentos.
*/

/**
 * Rota => [método, usa {quote}?].
 *
 * @return array<string, array{0: string, 1: bool}>
 */
function m3RouteInventory(): array
{
    return [
        'quotes.index' => ['GET', false],
        'quotes.export' => ['GET', false],
        'quotes.compare' => ['GET', false],
        'quotes.compare.export' => ['GET', false],
        'quotes.create' => ['GET', false],
        'quotes.store' => ['POST', false],
        'quotes.show' => ['GET', true],
        'quotes.answer' => ['PUT', true],
        'quotes.attachment' => ['GET', true],
        'quotes.destroy' => ['DELETE', true],
        'quotes.restore' => ['POST', true],
    ];
}

function m3Body($response): string
{
    return $response->baseResponse instanceof StreamedResponse ? (string) $response->streamedContent() : (string) $response->getContent();
}

beforeEach(function () {
    Storage::fake('local');
    $this->companyA = Company::factory()->create(['name' => 'Alvorada Comércio']);
    $this->companyB = Company::factory()->create(['name' => 'Boa Vista Suprimentos']);
    $this->a = quoteWorldFor($this->companyA, 'Alfa');
    $this->b = quoteWorldFor($this->companyB, 'Bravo');
    $this->adminA = companyAdminFor($this->companyA);
    $this->needles = ['Bravo', 'Boa Vista', $this->b['quote']->uuid, $this->b['product']->uuid, $this->b['supplier']->uuid, $this->b['contact']->uuid, $this->b['tender']->uuid, $this->b['item']->uuid, 'ORC-0001-B'];
});

it('lists every quotes.* route in the isolation inventory', function () {
    $names = collect(Route::getRoutes()->getRoutes())->map->getName()->filter(fn ($n) => is_string($n) && str_starts_with($n, 'quotes.'))->sort()->values()->all();

    expect($names)->toBe(collect(array_keys(m3RouteInventory()))->sort()->values()->all());
});

it('answers 404 for a quote of B on every {quote} route, for HTML and JSON, leaving quote and PDF intact', function () {
    $payload = answerPayload($this->companyA);

    foreach (m3RouteInventory() as $name => [$method, $usesQuote]) {
        if (! $usesQuote) {
            continue;
        }

        $url = route($name, $this->b['quote']);

        $this->actingAs($this->adminA)->call($method, $url, $payload)->assertNotFound();
        $this->actingAs($this->adminA)->json($method, $url, $payload)->assertNotFound();
    }

    $fresh = Quote::withoutGlobalScopes()->find($this->b['quote']->id);
    expect($fresh)->not->toBeNull()->and($fresh->status->value)->toBe('awaiting')->and($fresh->price)->toBeNull();
    Storage::disk('local')->assertExists($this->b['quote']->datasheet_path);
});

it('answers 404 on every route for the platform admin', function () {
    $admin = platformAdmin();

    foreach (m3RouteInventory() as $name => [$method, $usesQuote]) {
        $url = $usesQuote ? route($name, $this->a['quote']) : route($name);

        $this->actingAs($admin)->call($method, $url, [])->assertNotFound();
    }
});

it('rejects any id of company B in the request body and creates nothing', function (string $field) {
    $before = Quote::withoutGlobalScopes()->count();
    $a = $this->a;
    $b = $this->b;

    $overrides = match ($field) {
        'product' => ['product' => $b['product']->uuid],
        'supplier' => ['suppliers' => [$b['supplier']->uuid], 'contacts' => [$b['supplier']->uuid => $b['contact']->uuid]],
        'contact' => ['contacts' => [$a['supplier']->uuid => $b['contact']->uuid]],
        'tender_item' => ['tender_item' => $b['item']->uuid],
        'mixed' => ['suppliers' => [$a['supplier']->uuid, $b['supplier']->uuid], 'contacts' => [$a['supplier']->uuid => $a['contact']->uuid, $b['supplier']->uuid => $b['contact']->uuid]],
    };

    $this->actingAs($this->adminA)->post(route('quotes.store'), quotePayload($this->companyA, $a, $overrides))->assertSessionHasErrors();

    expect(Quote::withoutGlobalScopes()->count())->toBe($before);
})->with(['product', 'supplier', 'contact', 'tender_item', 'mixed']);

it('rejects a contact of another supplier, an item of another product and an inactive supplier in the same company', function () {
    $other = Supplier::factory()->create(['company_id' => $this->companyA->id, 'name' => 'Outro Fornecedor A']);
    $otherContact = SupplierContact::factory()->primary()->create(['supplier_id' => $other->id]);
    $inactive = Supplier::factory()->inactive()->create(['company_id' => $this->companyA->id]);
    $inactiveContact = SupplierContact::factory()->primary()->create(['supplier_id' => $inactive->id]);
    $otherProduct = Product::factory()->create(['company_id' => $this->companyA->id]);
    $before = Quote::withoutGlobalScopes()->count();

    $this->actingAs($this->adminA);

    $this->post(route('quotes.store'), quotePayload($this->companyA, $this->a, ['contacts' => [$this->a['supplier']->uuid => $otherContact->uuid]]))
        ->assertSessionHasErrors('contacts.'.$this->a['supplier']->uuid);
    $this->post(route('quotes.store'), quotePayload($this->companyA, $this->a, ['product' => $otherProduct->uuid, 'tender_item' => $this->a['item']->uuid]))
        ->assertSessionHasErrors('tender_item');
    $this->post(route('quotes.store'), quotePayload($this->companyA, $this->a, ['suppliers' => [$inactive->uuid], 'contacts' => [$inactive->uuid => $inactiveContact->uuid]]))
        ->assertSessionHasErrors('suppliers');

    expect(Quote::withoutGlobalScopes()->count())->toBe($before);
});

it('shows nothing of B in lists, CSVs, comparative, form and detail of A, even with filters pointing to B', function () {
    config(['ehda.rate_limits.exports_per_minute' => 1000]);
    $b = $this->b;
    $uris = [
        route('quotes.index'), route('quotes.index', ['period' => 'all']), route('quotes.export'), route('quotes.compare'), route('quotes.compare.export'),
        route('quotes.create'), route('quotes.create', ['product' => $b['product']->uuid, 'tender_item' => $b['item']->uuid, 'supplier' => $b['supplier']->uuid]),
        route('quotes.show', $this->a['quote']), route('quotes.attachment', $this->a['quote']),
        route('quotes.index', ['product' => $b['product']->uuid, 'supplier' => $b['supplier']->uuid, 'tender' => $b['tender']->uuid, 'q' => 'Bravo', 'period' => 'all']),
        route('quotes.export', ['product' => $b['product']->uuid, 'tender' => $b['tender']->uuid, 'period' => 'all']),
        route('quotes.compare', ['product' => $b['product']->uuid, 'tender_item' => $b['item']->uuid]),
        route('quotes.compare.export', ['product' => $b['product']->uuid, 'tender_item' => $b['item']->uuid]),
    ];

    foreach ($uris as $uri) {
        $response = $this->actingAs($this->adminA)->get($uri);
        expect($response->getStatusCode())->toBeLessThan(400, $uri);
        $body = m3Body($response);

        // (o termo digitado em q volta no campo de busca; por isso só os nomes dos registros contam)
        foreach (['Boa Vista', 'PE Bravo', $b['product']->name, $b['supplier']->name, $b['contact']->name, $b['product']->uuid.'"'] as $needle) {
            expect(str_contains($body, $needle))->toBeFalse("{$uri} contains {$needle}");
        }
    }

    $index = m3Body($this->actingAs($this->adminA)->get(route('quotes.index')));
    expect($index)->toContain('Produto Alfa')->and($index)->not->toContain($b['quote']->uuid);
});

it('limits the menu badge, the tabs and the filter options to the company', function () {
    $html = $this->actingAs($this->adminA)->get(route('quotes.index'))->getContent();

    expect($html)->toContain('Produto Alfa')->and($html)->toContain('Fornecedor Alfa')->and($html)->toContain('PE Alfa/2026')
        ->and($html)->not->toContain('Produto Bravo')->and($html)->not->toContain('Fornecedor Bravo')->and($html)->not->toContain('PE Bravo/2026');
    expect(app(NavigationBadges::class)->resolve('quotes.awaiting', $this->adminA))->toBe(1);
});

it('ignores forbidden fields in the body of store and answer', function () {
    $this->actingAs($this->adminA)->post(route('quotes.store'), quotePayload($this->companyA, $this->a, [
        'company_id' => $this->companyB->id, 'number' => 999, 'status' => 'answered', 'answered_by' => 1, 'response_days' => 99,
        'datasheet_path' => 'x.pdf', 'supplier_id' => $this->b['supplier']->id, 'contact_id' => $this->b['contact']->id, 'price' => '1,00',
    ]))->assertRedirect();

    $created = Quote::withoutGlobalScopes()->where('company_id', $this->companyA->id)->orderByDesc('id')->first();
    expect($created->company_id)->toBe($this->companyA->id)->and($created->number)->toBe(2)
        ->and($created->status->value)->toBe('awaiting')->and($created->answered_by)->toBeNull()->and($created->response_days)->toBeNull()
        ->and($created->datasheet_path)->toBeNull()->and($created->supplier_id)->toBe($this->a['supplier']->id)
        ->and($created->contact_id)->toBe($this->a['contact']->id)->and($created->price)->toBeNull();

    $quote = $this->a['quote'];
    $this->actingAs($this->adminA)->put(route('quotes.answer', $quote), answerPayload($this->companyA, [
        'company_id' => $this->companyB->id, 'status' => 'awaiting', 'answered_by' => 99, 'response_days' => 99, 'datasheet_path' => 'x.pdf', 'supplier_id' => $this->b['supplier']->id, 'number' => 500,
    ]))->assertRedirect(route('quotes.show', $quote));

    $fresh = Quote::withoutGlobalScopes()->find($quote->id);
    expect($fresh->company_id)->toBe($this->companyA->id)->and($fresh->status->value)->toBe('answered')->and($fresh->number)->toBe(1)
        ->and($fresh->answered_by)->toBe($this->adminA->id)->and($fresh->response_days)->toBe(2)
        ->and($fresh->datasheet_path)->toBe($quote->datasheet_path)->and($fresh->supplier_id)->toBe($this->a['supplier']->id);
});

it('numbers each company on its own and consecutively', function () {
    // A e B já têm o ORC-0001 (quoteWorldFor): cada uma segue a sua sequência.
    $this->actingAs($this->adminA)->post(route('quotes.store'), quotePayload($this->companyA, $this->a))->assertRedirect();
    $this->actingAs($this->adminA)->post(route('quotes.store'), quotePayload($this->companyA, $this->a))->assertRedirect();

    expect(Quote::withoutGlobalScopes()->where('company_id', $this->companyA->id)->orderBy('number')->pluck('number')->all())->toBe([1, 2, 3])
        ->and(Quote::withoutGlobalScopes()->where('company_id', $this->companyB->id)->pluck('number')->all())->toBe([1]);

    $adminB = companyAdminFor($this->companyB);
    $this->actingAs($adminB)->post(route('quotes.store'), quotePayload($this->companyB, $this->b))->assertRedirect();
    expect(Quote::withoutGlobalScopes()->where('company_id', $this->companyB->id)->orderBy('number')->pluck('number')->all())->toBe([1, 2]);
});

it('serves the PDF only from the quotes folder of the own company', function () {
    $quote = $this->a['quote'];
    $this->actingAs($this->adminA)->get(route('quotes.attachment', $quote))->assertOk();

    $bad = [
        $this->b['quote']->datasheet_path,
        $this->companyA->storagePath().'/quotes/../../'.$this->companyB->uuid.'/quotes/x.pdf',
        $this->companyA->storagePath().'/documents/'.basename($quote->datasheet_path),
        $this->companyA->storagePath().'/quotes/sub/'.basename($quote->datasheet_path),
    ];

    foreach ($bad as $path) {
        DB::table('quotes')->where('id', $quote->id)->update(['datasheet_path' => $path]);
        $this->actingAs($this->adminA)->get(route('quotes.attachment', $quote))->assertNotFound();
    }

    expect(str_starts_with($this->a['quote']->datasheet_path, 'companies/'.$this->companyA->uuid.'/quotes/'))->toBeTrue();
    expect(AuditLog::where('action', 'quotes.attachment_downloaded')->count())->toBe(1);
});
