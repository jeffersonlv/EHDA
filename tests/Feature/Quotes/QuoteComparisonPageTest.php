<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Models\Tender;
use App\Models\TenderItem;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/*
| M3 — tela do comparativo (plano 5.5, página): estados vazios, seed do protótipo, contexto, quantidade e CSV.
*/

function cmpBody($response): string
{
    return $response->baseResponse instanceof StreamedResponse ? (string) $response->streamedContent() : (string) $response->getContent();
}

it('reproduces the prototype with the seed: lowest price and cost, lowest lead, 3 of 4, ties on the other product', function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);
    $a = Company::query()->where('cnpj', DatabaseSeeder::COMPANY_A_CNPJ)->firstOrFail();
    $user = User::query()->where('email', 'a1@empresa-a.test')->firstOrFail();
    $detergent = Product::query()->forCompany($a)->where('name', 'Detergente neutro 5 L')->firstOrFail();
    $tender = Tender::query()->forCompany($a)->where('number', 'PE 045/2026')->firstOrFail();
    $item = TenderItem::query()->forCompany($a)->where('tender_id', $tender->id)->where('product_id', $detergent->id)->firstOrFail();

    $html = $this->actingAs($user)->get(route('quotes.compare', ['product' => $detergent->uuid, 'tender_item' => $item->uuid]))->assertOk()->getContent();

    expect($html)->toContain('R$ 4.800,00')->and($html)->toContain('R$ 4.900,00')->and($html)->toContain('R$ 4.960,00')
        ->and($html)->toContain('Custo total (400 Galão)')->and($html)->toContain('3 de 4')->and($html)->toContain('Aguardando há 2 dias')
        ->and($html)->toContain('5 dias')->and($html)->toContain('R$ 12,00/un com frete')->and($html)->toContain('Incluso (CIF)')
        ->and($html)->not->toContain('Simular')->and(substr_count($html, '>menor<'))->toBe(3);

    // O selo de menor preço e de menor custo ficam no Limpamais; o de menor prazo, no Hidroclean (5 dias).
    $rows = preg_split('/<tr[\s>]/', $html);
    $limpamais = collect($rows)->first(fn ($r) => str_contains($r, 'ORC-0234'));
    $hidroclean = collect($rows)->first(fn ($r) => str_contains($r, 'ORC-0233'));
    expect(substr_count($limpamais, '>menor<'))->toBe(2)->and(substr_count($hidroclean, '>menor<'))->toBe(1);

    // Desinfetante: empate de preço (dois selos), um custo e um prazo, mais 1 aguardando.
    $disinfectant = Product::query()->forCompany($a)->where('name', 'Desinfetante lavanda 5 L')->firstOrFail();
    $html = $this->actingAs($user)->get(route('quotes.compare', ['product' => $disinfectant->uuid]))->assertOk()->getContent();
    expect(substr_count($html, '>menor<'))->toBe(4)->and($html)->toContain('2 de 3');
});

it('shows the empty states: no quotes at all, product without quotes and product of another company', function () {
    Storage::fake('local');
    $a = Company::factory()->create();
    $b = Company::factory()->create();
    $wa = cadastrosFor($a, 'Alfa');
    $wb = quoteWorldFor($b, 'Bravo');
    $admin = companyAdminFor($a);

    $this->actingAs($admin)->get(route('quotes.compare'))->assertOk()->assertSee('Nenhum orçamento para comparar');

    Quote::factory()->forSupplier($wa['supplier'], $wa['contact'])->state(['product_id' => $wa['product']->id])->create();
    $other = Product::factory()->create(['company_id' => $a->id, 'name' => 'Sem Orçamento']);

    $this->actingAs($admin)->get(route('quotes.compare', ['product' => $other->uuid]))->assertOk()->assertSee('Produto sem orçamentos.');
    $this->actingAs($admin)->get(route('quotes.compare', ['product' => $wb['product']->uuid]))->assertOk()->assertSee('Produto sem orçamentos.')->assertDontSee('Produto Bravo');
    $this->actingAs($admin)->get(route('quotes.compare', ['product' => $wa['product']->uuid]))->assertOk()->assertSee('Nenhuma resposta ainda')->assertSee('0 de 1');
});

it('resolves the quantity: tender item, then a valid typed quantity, then the latest request; invalid values are ignored', function () {
    Storage::fake('local');
    $company = Company::factory()->create();
    $w = quoteWorldFor($company, 'Alfa');
    // O orçamento do mundo é do item (400); acrescenta dois respondidos para 300.
    foreach ([['A', '10.00', '100.00'], ['B', '11.00', '0.00']] as [$name, $price, $freight]) {
        $s = Supplier::factory()->create(['company_id' => $company->id, 'name' => "Fornecedor {$name}"]);
        SupplierContact::factory()->primary()->create(['supplier_id' => $s->id]);
        Quote::factory()->forSupplier($s)->state(['product_id' => $w['product']->id, 'reference_quantity' => '300.000', 'requested_at' => $company->today()->subDays(5)->toDateString()])->answered($price, 5, $freight)->create();
    }
    $admin = companyAdminFor($company);
    $url = fn (array $q) => route('quotes.compare', ['product' => $w['product']->uuid] + $q);

    // Sem contexto nem digitado: a quantidade do pedido mais recente (o do mundo, 400, solicitado há 2 dias).
    $this->actingAs($admin)->get($url([]))->assertSee('Custo total (400 Galão)')->assertSee('R$ 4.100,00')->assertSee('pedido para 300 Galão');
    // Digitada.
    $this->actingAs($admin)->get($url(['quantity' => '100']))->assertSee('Custo total (100 Galão)')->assertSee('R$ 1.100,00');
    $this->actingAs($admin)->get($url(['quantity' => '12,5']))->assertSee('Custo total (12,5 Galão)');
    // Inválida: ignorada (volta à do pedido mais recente), sem erro.
    foreach (['0', '-5', 'abc', '1e3', '99999999999999'] as $bad) {
        $this->actingAs($admin)->get($url(['quantity' => $bad]))->assertOk()->assertSee('Custo total (400 Galão)');
    }
    // O item do edital vence a quantidade digitada.
    $this->actingAs($admin)->get($url(['tender_item' => $w['item']->uuid, 'quantity' => '100']))->assertSee('Custo total (400 Galão)');
});

it('exports the comparative as CSV with the same rules, tie flags and an audit row', function () {
    Storage::fake('local');
    $company = Company::factory()->create();
    $w = quoteWorldFor($company, 'Alfa');
    foreach ([['A', '10.00'], ['B', '10.00']] as [$name, $price]) {
        $s = Supplier::factory()->create(['company_id' => $company->id, 'name' => "Fornecedor {$name}"]);
        SupplierContact::factory()->primary()->create(['supplier_id' => $s->id]);
        Quote::factory()->forSupplier($s)->state(['product_id' => $w['product']->id])->answered($price, 5, '0.00')->create();
    }
    $admin = companyAdminFor($company);

    $response = $this->actingAs($admin)->get(route('quotes.compare.export', ['product' => $w['product']->uuid]))->assertOk();
    $csv = cmpBody($response);
    $lines = explode("\n", trim(ltrim($csv, "\xEF\xBB\xBF")));

    expect($response->headers->get('Content-Type'))->toContain('text/csv')->and($csv)->toStartWith("\xEF\xBB\xBF")
        ->and($lines[0])->toContain('Menor preço')->and($lines[0])->toContain('Contato')
        ->and($lines)->toHaveCount(4)
        ->and($csv)->toContain('4000,00') // 10,00 × 400 + 0
        ->and(substr_count($csv, ';Sim;Sim;Sim'))->toBe(2); // empate: os dois com os três selos
    expect(AuditLog::where('action', 'quotes.compare_exported')->count())->toBe(1);
});
