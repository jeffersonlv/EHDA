<?php

use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Purchase;
use App\Models\Tender;
use App\Services\Dashboard\BillingAnalytics;
use Carbon\CarbonImmutable;

/*
| Análises de faturamento no painel (ADR-0022): período, isolamento, visibilidade por "Ver" e "Margens".
*/

beforeEach(function () {
    // Quarta-feira 02/12/2026, 12:00 em São Paulo.
    $this->travelTo(CarbonImmutable::parse('2026-12-02 12:00:00', 'America/Sao_Paulo'));
});

/**
 * Uma empresa com um edital pendente, um agendado, um vencido (ganho), uma nota fiscal e uma compra recebida no prazo.
 *
 * @return array<string, mixed>
 */
function analyticsWorld(Company $company, string $label): array
{
    $w = cadastrosFor($company, $label);
    $now = CarbonImmutable::now('America/Sao_Paulo');

    Tender::factory()->forPublicBody($w['publicBody'])->scheduled(3)->create(['number' => "AGE {$label}"]);
    Tender::factory()->forPublicBody($w['publicBody'])->pendingSession(2)->create(['number' => "PEN {$label}"]);
    Tender::factory()->forPublicBody($w['publicBody'])->scheduled(4)->create(['number' => "GAN {$label}", 'status' => 'won']);

    $tender = Tender::factory()->forPublicBody($w['publicBody'])->scheduled(5)->create(['number' => "EMP {$label}"]);
    $note = CommitmentNote::factory()->forTender($tender)->create(['issued_at' => $now->toDateString(), 'amount' => '1000.00']);
    $line = CommitmentNoteItem::factory()->forNote($note)->create(['quantity' => '2.000']);
    Invoice::factory()->forNote($note)->create(['issued_at' => $now->toDateString()]);
    Purchase::factory()->forItem($line)->forSupplier($w['supplier'])->create([
        'unit_cost' => '777.77', 'freight' => '333.33', 'purchased_at' => $now->toDateString(),
        'delivery_days' => 5, 'delivery_due_at' => $now->addDays(3)->toDateString(), 'received_at' => $now->toDateString(),
    ]);

    return $w;
}

/**
 * Valor de compra de analyticsWorld: 777,77 × 2 + 333,33 = R$ 1.888,87.
 */
const PURCHASE_VALUE = 'R$ 1.888,87';

function analyticsSection(string $html): string
{
    $pos = strpos($html, 'data-analytics');

    return $pos === false ? '' : substr($html, $pos);
}

it('defaults to the last six months, swaps an inverted range and caps it at 24 months', function () {
    $company = Company::factory()->create();

    [$from, $to] = BillingAnalytics::range(null, null, $company);
    expect($from->format('Y-m'))->toBe('2026-07')->and($to->format('Y-m'))->toBe('2026-12');

    [$from, $to] = BillingAnalytics::range('2026-10', '2026-08', $company);
    expect($from->format('Y-m'))->toBe('2026-08')->and($to->format('Y-m'))->toBe('2026-10');

    [$from, $to] = BillingAnalytics::range('2010-01', '2026-12', $company);
    expect($from->format('Y-m'))->toBe('2025-01')->and($to->format('Y-m'))->toBe('2026-12');

    [$from] = BillingAnalytics::range('nope', '2026-13', $company);
    expect($from->format('Y-m'))->toBe('2026-07');
});

it('counts every edital with a session in the period, pending ones included, and shows billing for the company', function () {
    $company = Company::factory()->create();
    analyticsWorld($company, 'A');
    $admin = companyAdminFor($company);

    $html = $this->actingAs($admin)->get(route('dashboard', ['de' => '2026-12', 'ate' => '2026-12']))->assertOk()->getContent();
    $section = analyticsSection($html);

    expect($section)->toContain('data-kpi="billed"')->toContain('data-kpi="committed"')->toContain('data-kpi="win"')
        ->toContain('Órgão A')->toContain('data-chart="billed"');
    // Três editais com sessão em dezembro (agendado, pendente e ganho), contados todos juntos.
    expect($section)->toMatch('/Órgão A<\/span>.*?<strong class="text-ink">3<\/strong>/s');
    expect($section)->toContain('Fornecedor A');
});

it('keeps the analytics of one company out of another company', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();
    analyticsWorld($companyA, 'A');
    analyticsWorld($companyB, 'B');

    $html = $this->actingAs(companyAdminFor($companyA))->get(route('dashboard', ['de' => '2026-12', 'ate' => '2026-12']))->getContent();

    expect($html)->toContain('Órgão A')->not->toContain('Órgão B')->not->toContain('Fornecedor B');
    expect(substr_count($html, 'Órgão A'))->toBeGreaterThan(0);
});

it('hides the money of a user without Resultado e pós-venda, and hides the purchase values without Margens', function () {
    $company = Company::factory()->create();
    analyticsWorld($company, 'A');

    // Sem pós-venda: nenhum valor de venda, faturado ou empenhado; ranking de fornecedores ausente.
    $noPostSale = userWithPermissions($company, ['tenders' => ['view'], 'public_bodies' => ['view']]);
    $html = $this->actingAs($noPostSale)->get(route('dashboard', ['de' => '2026-12', 'ate' => '2026-12']))->getContent();
    expect($html)->not->toContain('data-kpi="billed"')->not->toContain('data-chart="billed"')->not->toContain('data-rank="suppliers"')
        ->toContain('data-kpi="win"')->toContain('data-rank="orgs"');

    // Com pós-venda e fornecedores, mas sem Margens: ranking por quantidade, sem valor de compra.
    $noMargins = userWithPermissions($company, ['tenders' => ['view'], 'public_bodies' => ['view'], 'post_sale' => ['view'], 'suppliers' => ['view']]);
    $html = $this->actingAs($noMargins)->get(route('dashboard', ['de' => '2026-12', 'ate' => '2026-12']))->getContent();
    expect($html)->toContain('data-kpi="billed"')->toContain('data-rank="suppliers"')
        ->not->toContain(PURCHASE_VALUE)->toContain('compra');

    // Com Margens, o valor aparece.
    $margins = userWithPermissions($company, ['tenders' => ['view'], 'public_bodies' => ['view'], 'post_sale' => ['view'], 'suppliers' => ['view'], 'financials' => ['view']]);
    $html = $this->actingAs($margins)->get(route('dashboard', ['de' => '2026-12', 'ate' => '2026-12']))->getContent();
    expect($html)->toContain(PURCHASE_VALUE);
});

it('sums the invoices of the period and nothing outside it', function () {
    $company = Company::factory()->create();
    analyticsWorld($company, 'A');
    $admin = companyAdminFor($company);
    $this->actingAs($admin);

    // Nota de outro mês: não entra em dezembro.
    $tender = Tender::factory()->forPublicBody(cadastrosFor($company, 'X')['publicBody'])->scheduled(5)->create();
    $note = CommitmentNote::factory()->forTender($tender)->create(['issued_at' => '2026-11-10', 'amount' => '500.00']);
    $line = CommitmentNoteItem::factory()->forNote($note)->create();
    Invoice::factory()->forNote($note)->create(['issued_at' => '2026-11-10']);

    $expected = (int) InvoiceItem::query()->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
        ->where('invoices.issued_at', 'like', '2026-12-02%')->sum(DB::raw('round(invoice_items.amount * 100)'));

    $analytics = app(BillingAnalytics::class);
    $result = $analytics->for($admin, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'));

    expect($result['months'])->toHaveCount(1)->and($result['months'][0]['cents'])->toBe($expected)
        ->and($expected)->toBeGreaterThan(0);
    expect($line)->not->toBeNull();
});

it('does not grow the number of queries with the amount of data', function () {
    $company = Company::factory()->create();
    $admin = companyAdminFor($company);
    $analytics = app(BillingAnalytics::class);
    $this->actingAs($admin);

    $count = function () use ($analytics, $admin) {
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        $analytics->for($admin, CarbonImmutable::parse('2026-07-01'), CarbonImmutable::parse('2026-12-31'));

        return $queries;
    };

    // Aquecimento: carrega as permissões do usuário, que são cacheadas na requisição.
    $count();
    $empty = $count();
    analyticsWorld($company, 'A');
    analyticsWorld($company, 'C');

    expect($count())->toBe($empty);
});
