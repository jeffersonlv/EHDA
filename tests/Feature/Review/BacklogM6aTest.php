<?php

use App\Models\Company;
use App\Models\Document;
use App\Models\PriceSimulation;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Supplier;
use App\Models\Tender;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
| M6a — backlog: REV2-01 (contagens sem "Ver em Editais") e REV4-05 ("Salvar como nova" sem origem).
*/

beforeEach(function () {
    Storage::fake('local');
});

it('hides the tender counts of public bodies and documents without View in Tenders (REV2-01)', function () {
    $company = Company::factory()->create();
    $body = PublicBody::factory()->create(['company_id' => $company->id, 'name' => 'Prefeitura Sete']);
    foreach (range(1, 7) as $i) {
        Tender::factory()->forPublicBody($body)->create();
    }
    $document = Document::factory()->create(['company_id' => $company->id, 'name' => 'CND Sete']);
    $document->tenders()->attach(Tender::query()->withoutGlobalScopes()->first()->id, ['company_id' => $company->id]);

    $blind = userWithPermissions($company, ['public_bodies' => ['view'], 'documents' => ['view']]);
    $sighted = userWithPermissions($company, ['public_bodies' => ['view'], 'documents' => ['view'], 'tenders' => ['view']]);

    $bodies = $this->actingAs($blind)->get(route('public-bodies.index'))->assertOk()->getContent();
    expect($bodies)->not->toContain('Editais</th>')->not->toContain('>7</td>')->and($bodies)->toContain('Prefeitura Sete');
    $documents = $this->actingAs($blind)->get(route('documents.index'))->assertOk()->getContent();
    expect($documents)->not->toContain('Usado em')->not->toContain('Em 1 edital');

    expect($this->actingAs($sighted)->get(route('public-bodies.index'))->getContent())->toContain('Editais</button></th>')->toContain('>7</td>');
    expect($this->actingAs($sighted)->get(route('documents.index'))->getContent())->toContain('Usado em');
});

it('does not even run the tender counts without View in Tenders (REV2-01)', function () {
    $company = Company::factory()->create();
    PublicBody::factory()->create(['company_id' => $company->id]);
    $blind = userWithPermissions($company, ['public_bodies' => ['view']]);
    $queries = [];
    $this->actingAs($blind);
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });

    $this->get(route('public-bodies.index'))->assertOk();

    expect(collect($queries)->filter(fn ($sql) => str_contains($sql, 'from "tenders"'))->all())->toBe([]);
});

function savedSimulationWithOrigins(Company $company): PriceSimulation
{
    $world = quoteWorldFor($company, 'Alfa');
    $quote = answeredQuoteFor($world);

    return PriceSimulation::factory()->fromQuote($quote)->create(['tender_item_id' => $world['item']->id, 'title' => 'Original']);
}

it('"Save as new" copies product, quote and tender item on the server even without View in those modules (REV4-05)', function () {
    $company = Company::factory()->create();
    $origin = savedSimulationWithOrigins($company);
    $user = userWithPermissions($company, ['calculator' => ['view', 'create', 'update']]);

    $page = $this->actingAs($user)->get(route('price-simulations.show', $origin))->assertOk()->getContent();
    expect($page)->toContain('from='.$origin->uuid)->and($page)->not->toContain('name="quote"')->not->toContain('name="tender_item"');

    $this->actingAs($user)->post(route('price-simulations.store', ['from' => $origin->uuid]), simulationPayload(['title' => 'Cópia', 'quote' => 'forjado', 'tender_item' => 'forjado']))->assertSessionHasNoErrors();

    $copy = PriceSimulation::withoutGlobalScopes()->where('title', 'Cópia')->firstOrFail();
    expect($copy->id)->not->toBe($origin->id)->and($copy->product_id)->toBe($origin->product_id)->and($copy->quote_id)->toBe($origin->quote_id)
        ->and($copy->tender_item_id)->toBe($origin->tender_item_id)->and($copy->created_by)->toBe($user->id);
});

it('"Save as new" ignores forged origins in the body when there is no source simulation', function () {
    $company = Company::factory()->create();
    $other = Company::factory()->create();
    $foreign = savedSimulationWithOrigins($other);
    $user = userWithPermissions($company, ['calculator' => ['view', 'create']]);

    $this->actingAs($user)->post(route('price-simulations.store'), simulationPayload(['title' => 'Sem origem', 'product_id' => $foreign->product_id, 'quote_id' => $foreign->quote_id, 'tender_item_id' => $foreign->tender_item_id]))->assertSessionHasNoErrors();

    $copy = PriceSimulation::withoutGlobalScopes()->where('title', 'Sem origem')->firstOrFail();
    expect($copy->product_id)->toBeNull()->and($copy->quote_id)->toBeNull()->and($copy->tender_item_id)->toBeNull();
});

it('answers 404 when the source simulation of "Save as new" is of another company or does not exist (A x B)', function () {
    $a = Company::factory()->create();
    $b = Company::factory()->create();
    $foreign = savedSimulationWithOrigins($b);
    $admin = companyAdminFor($a);

    $this->actingAs($admin)->post(route('price-simulations.store', ['from' => $foreign->uuid]), simulationPayload())->assertNotFound();
    $this->actingAs($admin)->post(route('price-simulations.store', ['from' => '00000000-0000-4000-8000-000000000000']), simulationPayload())->assertNotFound();
    expect(PriceSimulation::withoutGlobalScopes()->count())->toBe(1);
});

it('hides the suppliers count of products without View in Suppliers (REV7-06)', function () {
    $company = Company::factory()->create();
    $product = Model::unguarded(fn () => Product::factory()->create(['company_id' => $company->id, 'name' => 'Produto Contado']));
    foreach (range(1, 7) as $i) {
        $product->suppliers()->attach(Supplier::factory()->create(['company_id' => $company->id])->id);
    }
    $blind = userWithPermissions($company, ['products' => ['view']]);
    $sighted = userWithPermissions($company, ['products' => ['view'], 'suppliers' => ['view']]);

    $html = $this->actingAs($blind)->get(route('products.index'))->assertOk()->getContent();
    expect($html)->toContain('Produto Contado')->not->toContain('>7</td>')->not->toContain('Fornecedores</th>');
    expect($this->actingAs($sighted)->get(route('products.index'))->getContent())->toContain('>7</td>');
});
