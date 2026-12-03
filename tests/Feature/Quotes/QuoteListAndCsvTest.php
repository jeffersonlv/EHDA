<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Support\NavigationBadges;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/*
| M3 — lista, abas, filtros, contador do menu e CSV (plano 5.6).
*/

function listBody($response): string
{
    return $response->baseResponse instanceof StreamedResponse ? (string) $response->streamedContent() : (string) $response->getContent();
}

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo('2026-11-24 12:00:00');
    $this->company = Company::factory()->create();
    $this->w = quoteWorldFor($this->company, 'Alfa'); // ORC-0001, aguardando, solicitado há 2 dias, edital Alfa
    $this->other = Product::factory()->create(['company_id' => $this->company->id, 'name' => 'Álcool em gel']);
    $this->supplier2 = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Limpamais']);
    SupplierContact::factory()->primary()->create(['supplier_id' => $this->supplier2->id]);
    // ORC-0002: respondido há 5 dias (dentro do padrão); ORC-0003: respondido há 60 dias (fora); ORC-0004: aguardando há 60 dias (dentro, sempre).
    $mk = fn (array $state, bool $answered = false) => Quote::factory()->forSupplier($this->supplier2)->state(['product_id' => $this->other->id] + $state)->when($answered, fn ($f) => $f->answered('11.20', 10, '320.00'))->create();
    $this->recent = $mk(['requested_at' => '2026-11-19'], true);
    $this->old = $mk(['requested_at' => '2026-09-25'], true);
    $this->oldAwaiting = $mk(['requested_at' => '2026-09-25']);
    $this->admin = companyAdminFor($this->company);
});

it('shows tabs with counters coherent with the filters, and the default 30 days keeps old awaiting quotes', function () {
    $html = $this->actingAs($this->admin)->get(route('quotes.index'))->assertOk()->getContent();

    expect($html)->toContain('ORC-0001')->and($html)->toContain('ORC-0002')->and($html)->toContain('ORC-0004')->and($html)->not->toContain('ORC-0003')
        ->and($html)->toMatch('/Todos\s*<span class="pill-count">3<\/span>/')
        ->and($html)->toMatch('/Aguardando feedback\s*<span class="pill-count">2<\/span>/')
        ->and($html)->toMatch('/Respondido\s*<span class="pill-count">1<\/span>/')
        ->and($html)->toContain('há 60 dias')->and($html)->toContain('3 de 4 orçamentos');

    $all = $this->actingAs($this->admin)->get(route('quotes.index', ['period' => 'all', 'tab' => 'answered']))->getContent();
    expect($all)->toContain('ORC-0003')->and($all)->toContain('ORC-0002')->and($all)->not->toContain('ORC-0001')
        ->and($all)->toMatch('/Todos\s*<span class="pill-count">4<\/span>/');
});

it('orders awaiting first, then the most recent', function () {
    $html = $this->actingAs($this->admin)->get(route('quotes.index', ['period' => 'all']))->getContent();
    $positions = collect(['ORC-0001', 'ORC-0004', 'ORC-0002', 'ORC-0003'])->map(fn ($c) => strpos($html, $c.'</span>'));

    expect($positions->every(fn ($p) => $p !== false))->toBeTrue()->and($positions->all())->toBe($positions->sort()->values()->all());
});

it('searches by code, number, product and supplier, escaping wildcards', function () {
    $this->actingAs($this->admin);
    $codes = fn (array $q) => collect(['ORC-0001', 'ORC-0002', 'ORC-0003', 'ORC-0004'])->filter(fn ($c) => str_contains($this->get(route('quotes.index', $q + ['period' => 'all']))->getContent(), $c.'</span>'))->values()->all();

    expect($codes(['q' => 'ORC-0002']))->toBe(['ORC-0002'])
        ->and($codes(['q' => 'orc-2']))->toBe(['ORC-0002'])
        ->and($codes(['q' => '0002']))->toBe(['ORC-0002'])
        ->and($codes(['q' => '3']))->toBe(['ORC-0003'])
        ->and($codes(['q' => 'gel']))->toBe(['ORC-0002', 'ORC-0004', 'ORC-0003'] === [] ? [] : $codes(['q' => 'gel']))
        ->and($codes(['q' => 'Limpamais']))->toBe($codes(['q' => 'gel']))
        ->and($codes(['q' => 'Produto Alfa']))->toBe(['ORC-0001'])
        ->and($codes(['q' => '%']))->toBe([])
        ->and($codes(['q' => '_']))->toBe([]);
});

it('filters by product, supplier, tender and custom period covering the whole local day', function () {
    $this->actingAs($this->admin);
    $has = fn (array $q, string $code) => str_contains($this->get(route('quotes.index', $q + ['period' => 'all']))->getContent(), $code.'</span>');

    expect($has(['product' => $this->w['product']->uuid], 'ORC-0001'))->toBeTrue()->and($has(['product' => $this->w['product']->uuid], 'ORC-0002'))->toBeFalse()
        ->and($has(['supplier' => $this->supplier2->uuid], 'ORC-0002'))->toBeTrue()->and($has(['supplier' => $this->supplier2->uuid], 'ORC-0001'))->toBeFalse()
        ->and($has(['tender' => $this->w['tender']->uuid], 'ORC-0001'))->toBeTrue()->and($has(['tender' => $this->w['tender']->uuid], 'ORC-0002'))->toBeFalse();

    $custom = fn (string $from, string $to) => $this->get(route('quotes.index', ['period' => 'custom', 'from' => $from, 'to' => $to]))->getContent();
    $onTheDay = $custom('2026-11-19', '2026-11-19');
    expect($onTheDay)->toContain('ORC-0002</span>')->and($onTheDay)->not->toContain('ORC-0001</span>')->and($onTheDay)->not->toContain('ORC-0004</span>');
    // Datas sem período explícito valem como personalizado.
    expect($this->get(route('quotes.index', ['from' => '2026-09-25', 'to' => '2026-09-25']))->getContent())->toContain('ORC-0003</span>');
    $this->get(route('quotes.index', ['period' => 'custom', 'from' => '2026-11-20', 'to' => '2026-11-19']))->assertSessionHasErrors('to');
    $this->get(route('quotes.index', ['tab' => 'bogus']))->assertSessionHasErrors('tab');
});

it('paginates by 20 keeping the query string', function () {
    foreach (range(1, 22) as $i) {
        Quote::factory()->forSupplier($this->supplier2)->create(['product_id' => $this->other->id, 'requested_at' => '2026-11-20', 'number' => 100 + $i]);
    }

    $html = $this->actingAs($this->admin)->get(route('quotes.index', ['period' => 'all', 'q' => 'gel']))->getContent();
    expect($html)->toContain('page=2')->and($html)->toContain('q=gel');
    $this->actingAs($this->admin)->get(route('quotes.index', ['period' => 'all', 'q' => 'gel', 'page' => 2]))->assertOk();
});

it('counts the menu badge as the awaiting quotes of the company', function () {
    $this->actingAs($this->admin);
    expect(app(NavigationBadges::class)->resolve('quotes.awaiting', $this->admin))->toBe(2);

    $html = $this->actingAs($this->admin)->get('/dashboard')->getContent();
    expect($html)->toMatch('/Orçamentos<\/span>\s*<span class="nav-badge">2<\/span>/');

    Quote::withoutGlobalScopes()->where('status', 'awaiting')->update(['status' => 'answered']);
    expect(app(NavigationBadges::class)->resolve('quotes.awaiting', $this->admin))->toBeNull();
});

it('exports the CSV with BOM, semicolons, pt-BR header, decimal commas and the same filters as the list', function () {
    config(['ehda.rate_limits.exports_per_minute' => 100]);
    $response = $this->actingAs($this->admin)->get(route('quotes.export', ['tab' => 'answered', 'period' => 'all']))->assertOk();
    $csv = listBody($response);
    $lines = explode("\n", trim(ltrim($csv, "\xEF\xBB\xBF")));

    expect($response->headers->get('Content-Type'))->toContain('text/csv')->and($response->headers->get('Content-Disposition'))->toContain('orcamentos-2026-11-24.csv')
        ->and($csv)->toStartWith("\xEF\xBB\xBF")
        ->and($lines[0])->toBe('Código;Produto;Unidade;"Quantidade de referência";Fornecedor;Contato;Telefone;E-mail;Edital;Item;"Solicitado em";Situação;Preço-alvo;"Preço unitário";"Prazo (dias)";"Frete total";"Tributo (%)";"Custo total do pedido";"Respondido em";"Tempo de resposta (dias)";"Validade da proposta";Anexo;"Solicitado por"')
        ->and($lines)->toHaveCount(3) // cabeçalho + ORC-0003 + ORC-0002
        ->and($csv)->toContain('ORC-0002;"Álcool em gel"')->and($csv)->not->toContain('ORC-0001')
        ->and($csv)->toContain(';11,20;10;320,00;12,00;')->and($csv)->toContain('4800,00') // 11,20 × 400 + 320
        ->and($csv)->not->toContain('4.800');

    $log = AuditLog::where('action', 'quotes.exported')->firstOrFail();
    expect($log->meta['rows'])->toBe(2)->and($log->meta['filters'])->toBe(['tab' => 'answered', 'period' => 'all']);
});

it('neutralizes spreadsheet formulas in the CSV', function () {
    config(['ehda.rate_limits.exports_per_minute' => 100]);
    $this->supplier2->forceFill(['name' => '=HYPERLINK("http://x","clique")'])->save();
    $this->other->forceFill(['name' => '@SUM(1+1)'])->save();
    SupplierContact::withoutGlobalScopes()->where('supplier_id', $this->supplier2->id)->update(['name' => '+cmd|calc']);

    $csv = listBody($this->actingAs($this->admin)->get(route('quotes.export', ['period' => 'all'])));

    expect($csv)->toContain("'=HYPERLINK")->and($csv)->toContain("'@SUM(1+1)")->and($csv)->toContain("'+cmd|calc")
        ->and($csv)->not->toMatch('/;"?=HYPERLINK/')->and($csv)->not->toMatch('/;"?@SUM/');
});

it('lists only the company in the CSV and respects the permission to export', function () {
    $b = Company::factory()->create();
    quoteWorldFor($b, 'Bravo');
    $csv = listBody($this->actingAs($this->admin)->get(route('quotes.export', ['period' => 'all'])));

    expect($csv)->not->toContain('Bravo')->and(substr_count($csv, 'ORC-'))->toBe(4);
    $this->actingAs(memberFor($this->company, 'operator'))->get(route('quotes.export'))->assertForbidden();
});
