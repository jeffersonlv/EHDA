<?php

use App\Models\Company;
use App\Models\PriceSimulation;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\StreamedResponse;

/*
| M4 — isolamento A × B (ADR-0003, plano 5.2) em TODAS as rotas da calculadora.
*/

/**
 * Rota => [método, usa {simulation}?].
 *
 * @return array<string, array{0: string, 1: bool}>
 */
function m4RouteInventory(): array
{
    return [
        'price-simulations.index' => ['GET', false],
        'price-simulations.preview' => ['POST', false],
        'price-simulations.saved' => ['GET', false],
        'price-simulations.export' => ['GET', false],
        'price-simulations.store' => ['POST', false],
        'price-simulations.show' => ['GET', true],
        'price-simulations.update' => ['PUT', true],
        'price-simulations.destroy' => ['DELETE', true],
    ];
}

function m4Body($response): string
{
    return $response->baseResponse instanceof StreamedResponse ? (string) $response->streamedContent() : (string) $response->getContent();
}

beforeEach(function () {
    config(['ehda.rate_limits.exports_per_minute' => 1000]);
    $this->companyA = Company::factory()->create(['name' => 'Alvorada Comércio']);
    $this->companyB = Company::factory()->create(['name' => 'Boa Vista Suprimentos']);
    $this->a = quoteWorldFor($this->companyA, 'Alfa');
    $this->b = quoteWorldFor($this->companyB, 'Bravo');
    $this->quoteA = answeredQuoteFor($this->a);
    $this->quoteB = answeredQuoteFor($this->b);
    $this->simA = PriceSimulation::factory()->fromQuote($this->quoteA)->forTenderItem($this->a['item'])->withReference('17.90')->create(['title' => 'Sim Alfa']);
    $this->simB = PriceSimulation::factory()->fromQuote($this->quoteB)->forTenderItem($this->b['item'])->withReference('17.90')->create(['title' => 'Sim Bravo']);
    $this->adminA = companyAdminFor($this->companyA);
    $this->needles = ['Bravo', 'Boa Vista', $this->simB->uuid, $this->quoteB->uuid, $this->b['product']->uuid, $this->b['tender']->uuid, $this->b['item']->uuid, $this->b['supplier']->name];
});

it('lists every price-simulations.* route in the isolation inventory', function () {
    $names = collect(Route::getRoutes()->getRoutes())->map->getName()->filter(fn ($n) => is_string($n) && str_starts_with($n, 'price-simulations.'))->sort()->values()->all();

    expect($names)->toBe(collect(array_keys(m4RouteInventory()))->sort()->values()->all());
});

it('answers 404 for a simulation of B on every {simulation} route, HTML and JSON, leaving it intact', function () {
    foreach (m4RouteInventory() as $name => [$method, $usesSimulation]) {
        if (! $usesSimulation) {
            continue;
        }

        $url = route($name, $this->simB);

        $this->actingAs($this->adminA)->call($method, $url, simulationPayload(['title' => 'Invadida']))->assertNotFound();
        $this->actingAs($this->adminA)->json($method, $url, simulationPayload(['title' => 'Invadida']))->assertNotFound();
    }

    $fresh = PriceSimulation::withoutGlobalScopes()->find($this->simB->id);
    expect($fresh)->not->toBeNull()->and($fresh->title)->toBe('Sim Bravo');
});

it('answers 404 on every route for the platform admin', function () {
    $admin = platformAdmin();

    foreach (m4RouteInventory() as $name => [$method, $usesSimulation]) {
        $url = $usesSimulation ? route($name, $this->simA) : route($name);

        $this->actingAs($admin)->call($method, $url, [])->assertNotFound();
    }
});

it('opens a blank calculator for a quote or tender item of B, with no value, name or warning from B', function () {
    foreach ([['quote' => $this->quoteB->uuid], ['tender_item' => $this->b['item']->uuid], ['quote' => $this->quoteB->uuid, 'tender_item' => $this->b['item']->uuid]] as $query) {
        $response = $this->actingAs($this->adminA)->get(route('price-simulations.index', $query))->assertOk()->assertDontSee('value="11,20"', false)->assertDontSee('ainda não foi respondido');

        foreach ($this->needles as $needle) {
            expect(m4Body($response))->not->toContain($needle);
        }
    }
});

it('rejects a quote or tender item of B on store and preview and saves nothing', function (string $field) {
    $before = PriceSimulation::withoutGlobalScopes()->count();
    $value = $field === 'quote' ? $this->quoteB->uuid : $this->b['item']->uuid;

    $this->actingAs($this->adminA)->post(route('price-simulations.store'), simulationPayload([$field => $value]))->assertSessionHasErrors($field);
    $this->actingAs($this->adminA)->post(route('price-simulations.preview'), simulationPayload([$field => $value]))->assertSessionHasErrors($field);

    expect(PriceSimulation::withoutGlobalScopes()->count())->toBe($before);
})->with(['quote', 'tender_item']);

it('shows nothing of B in the tool, lists, CSV and tender detail of A, even with filters pointing to B', function () {
    $b = $this->b;
    $uris = [
        route('price-simulations.index'), route('price-simulations.saved'), route('price-simulations.export'), route('price-simulations.show', $this->simA),
        route('price-simulations.saved', ['tender' => $b['tender']->uuid, 'q' => 'Bravo', 'period' => 'all']),
        route('price-simulations.export', ['tender' => $b['tender']->uuid, 'q' => 'Bravo']),
        route('price-simulations.saved', ['verdict' => 'worth_it', 'origin' => 'quote']),
        route('tenders.show', $this->a['tender']), route('tenders.edit', $this->a['tender']),
    ];

    foreach ($uris as $uri) {
        $response = $this->actingAs($this->adminA)->get($uri);
        expect($response->getStatusCode())->toBe(200, $uri);

        foreach ($this->needles as $needle) {
            expect(m4Body($response))->not->toContain($needle, "{$needle} em {$uri}");
        }
    }

    $this->actingAs($this->adminA)->get(route('price-simulations.saved', ['tender' => $b['tender']->uuid]))->assertOk()->assertDontSee('Sim Alfa')->assertSee('Nenhuma simulação encontrada');
    $this->actingAs($this->adminA)->get(route('price-simulations.saved'))->assertSee('Sim Alfa');
});

it('ignores fields of B, client results and identity in the body: the server calculates and A owns the row', function () {
    $this->actingAs($this->adminA)->post(route('price-simulations.store'), simulationPayload([
        'company_id' => $this->companyB->id, 'product_id' => $this->b['product']->id, 'final_price' => '0,01', 'net_margin' => '9999', 'worth_it' => '0', 'created_by' => 12345, 'calculation_version' => 7,
    ]))->assertRedirect();

    $s = PriceSimulation::withoutGlobalScopes()->where('company_id', $this->companyA->id)->latest('id')->firstOrFail();
    expect((string) $s->final_price)->toBe('15.69')->and($s->product_id)->toBeNull()->and($s->created_by)->toBe($this->adminA->id)->and($s->calculation_version)->toBe(2)
        ->and(PriceSimulation::withoutGlobalScopes()->where('company_id', $this->companyB->id)->count())->toBe(1);
});
