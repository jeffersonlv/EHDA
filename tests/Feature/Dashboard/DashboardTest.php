<?php

use App\Models\AuditLog;
use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Company;
use App\Models\Document;
use App\Models\Purchase;
use App\Models\Quote;
use App\Models\Tender;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
| M6a — painel (plano 2): cartões e alertas no sistema, isolamento, visibilidade por "Ver", consultas constantes.
*/

beforeEach(function () {
    Storage::fake('local');
    // Quarta-feira 02/12/2026, 12:00 em São Paulo (15:00 UTC).
    $this->travelTo(CarbonImmutable::parse('2026-12-02 12:00:00', 'America/Sao_Paulo'));
});

/**
 * Dados de painel de uma empresa: $n de cada fonte, mais "iscas" que NÃO devem contar (fora da janela, recebida, outro
 * mês, documento de edital). Crie antes do actingAs().
 *
 * @return array<string, mixed>
 */
function dashWorld(Company $company, int $n = 1, string $tag = 'A'): array
{
    $w = cadastrosFor($company, $tag);
    $local = CarbonImmutable::now('America/Sao_Paulo');
    $lines = [];

    for ($i = 1; $i <= $n; $i++) {
        Tender::factory()->forPublicBody($w['publicBody'])->scheduled(3)->create(['number' => "SES {$tag}{$i}"]);
        Tender::factory()->forPublicBody($w['publicBody'])->pendingSession(2)->create(['number' => "PEN {$tag}{$i}"]);
        Quote::factory()->forSupplier($w['supplier'], $w['contact'])->create(['product_id' => $w['product']->id, 'requested_at' => $local->subDays(10)->toDateString()]);
        Document::factory()->create(['company_id' => $company->id, 'name' => "Vencido {$tag}{$i}", 'valid_until' => $local->subDays(4)->toDateString()]);
        Document::factory()->create(['company_id' => $company->id, 'name' => "Vencendo {$tag}{$i}", 'valid_until' => $local->addDays(10)->toDateString()]);

        $tender = Tender::factory()->forPublicBody($w['publicBody'])->scheduled(40)->create(['number' => "EMP {$tag}{$i}"]);
        $note = CommitmentNote::factory()->forTender($tender)->create(['issued_at' => $local->toDateString(), 'amount' => '1851.84']);
        $line = CommitmentNoteItem::factory()->forNote($note)->create();
        $lines[] = Purchase::factory()->forItem($line)->forSupplier($w['supplier'])->create([
            'unit_cost' => '777.77', 'freight' => '333.33', 'delivery_days' => 5, 'purchased_at' => $local->subDays(8)->toDateString(), 'delivery_due_at' => $local->subDays(3)->toDateString(),
        ]);
    }

    // Isca: previstas nos próximos 7 dias (contam como "previstas", não como atrasadas).
    $tender = Tender::factory()->forPublicBody($w['publicBody'])->scheduled(40)->create(['number' => "UPC {$tag}"]);
    $line = CommitmentNoteItem::factory()->forNote(CommitmentNote::factory()->forTender($tender)->create(['issued_at' => $local->subMonth()->toDateString(), 'amount' => '999.00']))->create();
    Purchase::factory()->forItem($line)->forSupplier($w['supplier'])->create(['delivery_days' => 4, 'purchased_at' => $local->toDateString(), 'delivery_due_at' => $local->addDays(4)->toDateString()]);

    // Iscas que NÃO entram: sessão fora da janela, compra já recebida, compra sem prazo, documento de edital vencido, orçamento respondido.
    Tender::factory()->forPublicBody($w['publicBody'])->scheduled(20)->create(['number' => "FAR {$tag}"]);
    $tender = Tender::factory()->forPublicBody($w['publicBody'])->scheduled(40)->create(['number' => "REC {$tag}"]);
    $line = CommitmentNoteItem::factory()->forNote(CommitmentNote::factory()->forTender($tender)->create(['issued_at' => $local->subMonths(2)->toDateString(), 'amount' => '5.00']))->create();
    Purchase::factory()->forItem($line)->forSupplier($w['supplier'])->create(['delivery_days' => 1, 'purchased_at' => $local->subDays(20)->toDateString(), 'delivery_due_at' => $local->subDays(19)->toDateString(), 'received_at' => $local->subDays(18)->toDateString()]);
    Document::factory()->create(['company_id' => $company->id, 'tender_id' => $tender->id, 'name' => "Específico {$tag}", 'valid_until' => $local->subDays(30)->toDateString()]);
    Quote::factory()->forSupplier($w['supplier'], $w['contact'])->answered()->create(['product_id' => $w['product']->id]);

    return $w;
}

function card($html, string $key): ?string
{
    return preg_match('/<section[^>]*data-card="'.$key.'".*?<\/section>/s', $html, $m) === 1 ? $m[0] : null;
}

function cardValue(string $html, string $key): ?int
{
    $section = card($html, $key);

    return $section !== null && preg_match('/data-value>(\d+)</', $section, $m) === 1 ? (int) $m[1] : null;
}

it('shows the six cards with the numbers of the company and the alerts', function () {
    $company = Company::factory()->create();
    dashWorld($company, 2);
    $admin = companyAdminFor($company);

    $html = $this->actingAs($admin)->get(route('dashboard'))->assertOk()->getContent();

    expect(cardValue($html, 'sessions'))->toBe(2)->and(cardValue($html, 'pending'))->toBe(2)->and(cardValue($html, 'quotes'))->toBe(2)
        ->and(cardValue($html, 'documents'))->toBe(4)->and(cardValue($html, 'commitments'))->toBe(2)->and(cardValue($html, 'purchases'))->toBe(2)
        ->and(card($html, 'quotes'))->toContain('2 há mais de 7 dias')
        ->and(card($html, 'documents'))->toContain('2 já vencidas')
        ->and(card($html, 'commitments'))->toContain('R$ 3.703,68')
        ->and(card($html, 'purchases'))->toContain('1 prevista nos próximos 7 dias')
        ->and(card($html, 'sessions'))->toContain('Próxima: 05/12 às ');
    expect($html)->toContain('data-alert="purchase"')->and($html)->toContain('data-alert="document"')->and($html)->toContain('data-alert="quote"')
        ->and($html)->toContain('data-alert="pending"')->and($html)->toContain('data-alert="session"')
        ->and(substr_count($html, 'data-alert='))->toBeLessThanOrEqual(10);
});

it('links the cards to the filtered lists that show the same count', function () {
    $company = Company::factory()->create();
    dashWorld($company, 2);
    $admin = companyAdminFor($company);

    $html = $this->actingAs($admin)->get(route('dashboard'))->getContent();
    expect(card($html, 'sessions'))->toContain(e(route('tenders.index', ['tab' => 'scheduled', 'period' => 'next7'])));

    // Clicar no cartão leva à lista com a mesma contagem (A3).
    $sessions = $this->actingAs($admin)->get(route('tenders.index', ['tab' => 'scheduled', 'period' => 'next7']))->getContent();
    $pending = $this->actingAs($admin)->get(route('tenders.index', ['tab' => 'pending']))->getContent();
    expect($sessions)->toContain('SES A1')->toContain('SES A2')->not->toContain('FAR A')
        ->and($pending)->toContain('PEN A1')->toContain('PEN A2');
});

it('uses the company timezone for the 7-day window (end of day today+7 local)', function () {
    $company = Company::factory()->create();
    $w = cadastrosFor($company, 'T');
    // 02/12 23:30 em São Paulo; hoje+7 = 09/12.
    $this->travelTo(CarbonImmutable::parse('2026-12-02 23:30:00', 'America/Sao_Paulo'));
    $at = fn (string $local) => CarbonImmutable::parse($local, 'America/Sao_Paulo')->utc();
    Tender::factory()->forPublicBody($w['publicBody'])->create(['number' => 'IN', 'session_at' => $at('2026-12-09 23:00:00')]);
    Tender::factory()->forPublicBody($w['publicBody'])->create(['number' => 'OUT', 'session_at' => $at('2026-12-10 00:30:00')]);
    Tender::factory()->forPublicBody($w['publicBody'])->create(['number' => 'LATER', 'session_at' => $at('2026-12-02 23:45:00')]);

    $html = $this->actingAs(companyAdminFor($company))->get(route('dashboard'))->getContent();

    expect(cardValue($html, 'sessions'))->toBe(2);
});

it('counts the month of commitment notes by its first and last day', function () {
    $company = Company::factory()->create();
    $w = cadastrosFor($company, 'M');
    foreach (['2026-11-30' => '1.00', '2026-12-01' => '10.00', '2026-12-31' => '20.00', '2027-01-01' => '40.00'] as $date => $amount) {
        $tender = Tender::factory()->forPublicBody($w['publicBody'])->create();
        CommitmentNote::factory()->forTender($tender)->create(['issued_at' => $date, 'amount' => $amount]);
    }

    $html = $this->actingAs(companyAdminFor($company))->get(route('dashboard'))->getContent();

    expect(cardValue($html, 'commitments'))->toBe(2)->and(card($html, 'commitments'))->toContain('R$ 30,00');
});

it('counts only data of the own company (A x B)', function () {
    $a = Company::factory()->create();
    $b = Company::factory()->create();
    dashWorld($b, 3, 'B');
    dashWorld($a, 1, 'A');
    $admin = companyAdminFor($a);

    $html = $this->actingAs($admin)->get(route('dashboard'))->getContent();

    expect(cardValue($html, 'sessions'))->toBe(1)->and(cardValue($html, 'pending'))->toBe(1)->and(cardValue($html, 'quotes'))->toBe(1)
        ->and(cardValue($html, 'documents'))->toBe(2)->and(cardValue($html, 'commitments'))->toBe(1)->and(cardValue($html, 'purchases'))->toBe(1)
        ->and($html)->not->toContain('SES B')->not->toContain('PEN B')->not->toContain('Vencido B')->not->toContain('R$ 5.555,52');
});

it('hides each card and its alerts without View in the source module, even the number', function (array $matrix, array $visible) {
    $company = Company::factory()->create();
    dashWorld($company, 1);
    $user = userWithPermissions($company, $matrix);

    $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();

    foreach (['sessions', 'pending', 'quotes', 'documents', 'commitments', 'purchases'] as $key) {
        expect(card($html, $key) !== null)->toBe(in_array($key, $visible, true), $key);
    }
})->with([
    'only documents' => [['documents' => ['view']], ['documents']],
    'only quotes' => [['quotes' => ['view']], ['quotes']],
    'only tenders' => [['tenders' => ['view']], ['sessions', 'pending']],
    'post-sale without tenders' => [['post_sale' => ['view']], []],
    'tenders and post-sale' => [['tenders' => ['view'], 'post_sale' => ['view']], ['sessions', 'pending', 'commitments', 'purchases']],
    'nothing relevant' => [['suppliers' => ['view']], []],
]);

it('hides alerts of sources the user cannot see', function () {
    $company = Company::factory()->create();
    dashWorld($company, 1);
    $user = userWithPermissions($company, ['documents' => ['view']]);

    $html = $this->actingAs($user)->get(route('dashboard'))->getContent();

    expect($html)->toContain('data-alert="document"')->not->toContain('data-alert="quote"')->not->toContain('data-alert="pending"')->not->toContain('data-alert="purchase"')
        ->and($html)->not->toContain('PEN A1')->not->toContain('Produto A')->not->toContain('Fornecedor A');
});

it('never shows purchase values, freight or margins, for Operator, Manager or Admin', function (string $role) {
    $company = Company::factory()->create();
    dashWorld($company, 2);
    $user = memberFor($company, $role);

    $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();

    expect($html)->not->toContain('777,77')->not->toContain('333,33')->not->toContain('777.77')->not->toContain('333.33')
        ->and($html)->not->toContain('Margem')->not->toContain('margem');
    // Valores de venda em R$ ficam no cartão de empenhos e nas análises de faturamento (ADR-0022, só com pós-venda).
    $withoutSaleValues = preg_replace(['/<section[^>]*data-card="commitments".*?<\/section>/s', '/<section[^>]*data-analytics.*$/s'], '', $html);
    expect($withoutSaleValues)->not->toMatch('/R\$\s*\d/');
})->with(['operator', 'manager', 'admin']);

it('keeps the number of queries constant between 1 and 60 records per source and at most 20 (12 do painel + 4 das análises + 1 do menu de módulo adicional + 1 da tendência de orçamentos + 1 da tendência de editais cadastrados, ADR-0024 + 1 do contador de chamados de suporte no menu, ADR-0028)', function () {
    $small = Company::factory()->create();
    $large = Company::factory()->create();
    dashWorld($small, 1, 'S');
    dashWorld($large, 60, 'L');
    $count = function (Company $company): int {
        $user = companyAdminFor($company);
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });
        test()->actingAs($user)->get(route('dashboard'))->assertOk();

        return count($queries);
    };

    $one = $count($small);
    $many = $count($large);

    expect($one)->toBeLessThanOrEqual(20)->and($many)->toBe($one);
});

it('shows the menu badges equal to the cards without repeating the counts', function () {
    $company = Company::factory()->create();
    dashWorld($company, 2);
    $admin = companyAdminFor($company);

    $html = $this->actingAs($admin)->get(route('dashboard'))->getContent();

    expect($html)->toContain('nav-badge');
    expect(preg_match_all('/<span class="nav-badge">(\d+)<\/span>/', $html, $m))->toBeGreaterThan(0);
    expect(array_map('intval', array_unique($m[1])))->toContain(2, 4);
});

it('shows the empty state of the alerts when nothing needs attention', function () {
    $company = Company::factory()->create();
    $admin = companyAdminFor($company);

    $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertSee('Nada precisa da sua atenção agora.');
});

it('marks a purchase as received without Margens and removes it from the card and the alerts (A6)', function () {
    $company = Company::factory()->create();
    dashWorld($company, 1);
    $operator = memberFor($company, 'operator');
    $purchase = Purchase::withoutGlobalScopes()->where('company_id', $company->id)->whereNull('received_at')->orderBy('delivery_due_at')->firstOrFail();
    $line = CommitmentNoteItem::withoutGlobalScopes()->findOrFail($purchase->commitment_note_item_id);
    $tender = Tender::withoutGlobalScopes()->findOrFail(CommitmentNote::withoutGlobalScopes()->findOrFail($line->commitment_note_id)->tender_id);

    expect(cardValue($this->actingAs($operator)->get(route('dashboard'))->getContent(), 'purchases'))->toBe(1);

    $this->actingAs($operator)->get(route('tenders.post-sale.show', $tender))->assertOk()->assertSee('Marcar como recebida');
    $this->actingAs($operator)->patch(route('tenders.purchases.received', [$tender, $line]))->assertRedirect(route('tenders.post-sale.show', $tender))->assertSessionHas('status');

    $fresh = Purchase::withoutGlobalScopes()->findOrFail($purchase->id);
    expect($fresh->received_at->toDateString())->toBe('2026-12-02')->and($fresh->received_by)->toBe($operator->id)
        ->and((string) $fresh->unit_cost)->toBe('777.77');

    $audit = AuditLog::query()->where('action', 'purchases.received')->firstOrFail();
    expect(json_encode($audit->meta))->not->toContain('777')->not->toContain('333');

    $html = $this->actingAs($operator)->get(route('dashboard'))->getContent();
    expect(cardValue($html, 'purchases'))->toBe(0)->and($html)->not->toContain('Entrega atrasada');

    $this->actingAs($operator)->get(route('tenders.post-sale.show', $tender))->assertSee('Recebida em 02/12')->assertSee('Desfazer recebimento');
    $this->actingAs($operator)->delete(route('tenders.purchases.unreceived', [$tender, $line]))->assertRedirect();
    expect(Purchase::withoutGlobalScopes()->findOrFail($purchase->id)->received_at)->toBeNull()
        ->and(AuditLog::query()->where('action', 'purchases.unreceived')->count())->toBe(1);
});

it('requires Edit in post-sale to mark a purchase as received', function () {
    $company = Company::factory()->create();
    dashWorld($company, 1);
    $viewer = userWithPermissions($company, ['tenders' => ['view'], 'post_sale' => ['view']]);
    $purchase = Purchase::withoutGlobalScopes()->where('company_id', $company->id)->whereNull('received_at')->firstOrFail();
    $line = CommitmentNoteItem::withoutGlobalScopes()->findOrFail($purchase->commitment_note_item_id);
    $tender = Tender::withoutGlobalScopes()->findOrFail(CommitmentNote::withoutGlobalScopes()->findOrFail($line->commitment_note_id)->tender_id);

    $this->actingAs($viewer)->get(route('tenders.post-sale.show', $tender))->assertOk()->assertDontSee('Marcar como recebida');
    $this->actingAs($viewer)->patch(route('tenders.purchases.received', [$tender, $line]))->assertForbidden();
    expect(Purchase::withoutGlobalScopes()->findOrFail($purchase->id)->received_at)->toBeNull();
});

it('answers 404 when marking the purchase of another company or another tender as received (A x B, A x A)', function () {
    $a = Company::factory()->create();
    $b = Company::factory()->create();
    dashWorld($a, 1, 'A');
    dashWorld($b, 1, 'B');
    $purchaseA = Purchase::withoutGlobalScopes()->where('company_id', $a->id)->whereNull('received_at')->firstOrFail();
    $purchaseB = Purchase::withoutGlobalScopes()->where('company_id', $b->id)->whereNull('received_at')->firstOrFail();
    $lineOf = fn (Purchase $p) => CommitmentNoteItem::withoutGlobalScopes()->findOrFail($p->commitment_note_item_id);
    $tenderOf = fn (CommitmentNoteItem $l) => Tender::withoutGlobalScopes()->findOrFail(CommitmentNote::withoutGlobalScopes()->findOrFail($l->commitment_note_id)->tender_id);
    $admin = companyAdminFor($a);

    // Compra da B, edital da B.
    $this->actingAs($admin)->patch(route('tenders.purchases.received', [$tenderOf($lineOf($purchaseB)), $lineOf($purchaseB)]))->assertNotFound();
    // Compra da B sob o edital da A.
    $this->actingAs($admin)->patch(route('tenders.purchases.received', [$tenderOf($lineOf($purchaseA)), $lineOf($purchaseB)]))->assertNotFound();
    // Compra da A sob outro edital da A (A x A').
    $other = Tender::withoutGlobalScopes()->where('company_id', $a->id)->where('id', '!=', $tenderOf($lineOf($purchaseA))->id)->firstOrFail();
    $this->actingAs($admin)->patch(route('tenders.purchases.received', [$other, $lineOf($purchaseA)]))->assertNotFound();

    expect(Purchase::withoutGlobalScopes()->whereNotNull('received_at')->where('id', '!=', 0)->where('company_id', $a->id)->count())->toBe(1) // só a isca já recebida
        ->and(Purchase::withoutGlobalScopes()->findOrFail($purchaseB->id)->received_at)->toBeNull();
});

it('applies the day limits of today, +7 and -7 exactly', function () {
    $company = Company::factory()->create();
    $w = cadastrosFor($company, 'L');
    $local = CarbonImmutable::now('America/Sao_Paulo');
    $docs = $company->documentAlertDays();

    // Orçamentos: solicitado há 7 dias entra em "há mais de 7 dias"; há 6 não.
    foreach ([7, 6] as $days) {
        Quote::factory()->forSupplier($w['supplier'], $w['contact'])->create(['product_id' => $w['product']->id, 'requested_at' => $local->subDays($days)->toDateString()]);
    }
    // Documentos: hoje e hoje+30 vencem em breve; ontem venceu; hoje+31 está fora do alerta.
    foreach ([0, $docs, -1, $docs + 1] as $offset) {
        Document::factory()->create(['company_id' => $company->id, 'valid_until' => $local->addDays($offset)->toDateString()]);
    }
    // Compras: entrega ontem (atrasada), hoje e hoje+7 (previstas), hoje+8 (fora).
    foreach ([-1, 0, 7, 8] as $offset) {
        $tender = Tender::factory()->forPublicBody($w['publicBody'])->scheduled(40)->create();
        $line = CommitmentNoteItem::factory()->forNote(CommitmentNote::factory()->forTender($tender)->create(['issued_at' => $local->toDateString(), 'amount' => '1.00']))->create();
        Purchase::factory()->forItem($line)->forSupplier($w['supplier'])->create(['delivery_days' => 1, 'delivery_due_at' => $local->addDays($offset)->toDateString()]);
    }

    $html = $this->actingAs(companyAdminFor($company))->get(route('dashboard'))->getContent();

    expect(cardValue($html, 'quotes'))->toBe(2)->and(card($html, 'quotes'))->toContain('1 há mais de 7 dias')
        ->and(cardValue($html, 'documents'))->toBe(3)->and(card($html, 'documents'))->toContain('1 já vencida')
        ->and(cardValue($html, 'purchases'))->toBe(1)->and(card($html, 'purchases'))->toContain('2 previstas nos próximos 7 dias');
});

it('classifies the alerts by date in the company timezone around midnight (REV7-01)', function () {
    $company = Company::factory()->create();
    $w = cadastrosFor($company, 'D');
    // 02/12 00:10 em São Paulo = 03:10 UTC: "hoje" local já é 02/12.
    $this->travelTo(CarbonImmutable::parse('2026-12-02 00:10:00', 'America/Sao_Paulo'));
    Document::factory()->create(['company_id' => $company->id, 'name' => 'Vence Hoje', 'valid_until' => '2026-12-02']);
    Document::factory()->create(['company_id' => $company->id, 'name' => 'Venceu Ontem', 'valid_until' => '2026-12-01']);
    $tender = Tender::factory()->forPublicBody($w['publicBody'])->scheduled(40)->create(['number' => 'ENT HOJE']);
    $line = CommitmentNoteItem::factory()->forNote(CommitmentNote::factory()->forTender($tender)->create(['issued_at' => '2026-12-02', 'amount' => '1.00']))->create();
    Purchase::factory()->forItem($line)->forSupplier($w['supplier'])->create(['delivery_days' => 1, 'delivery_due_at' => '2026-12-02']);

    $html = $this->actingAs(companyAdminFor($company))->get(route('dashboard'))->getContent();

    expect($html)->toContain('Vence hoje')->toContain('Venceu em 01/12/2026')->not->toContain('Venceu em 02/12/2026')
        ->toContain('Entrega hoje: ENT HOJE')->not->toContain('Entrega atrasada: ENT HOJE')
        ->and(cardValue($html, 'purchases'))->toBe(0)->and(cardValue($html, 'documents'))->toBe(2);
});

it('does not let one alert type starve another: at most 3 per type inside the 10 (REV7-07)', function () {
    $company = Company::factory()->create();
    $w = cadastrosFor($company, 'K');
    foreach (range(1, 6) as $i) {
        Tender::factory()->forPublicBody($w['publicBody'])->pendingSession($i)->create(['number' => "PEND {$i}"]);
    }
    foreach (range(1, 4) as $i) {
        Tender::factory()->forPublicBody($w['publicBody'])->scheduled(2)->create(['number' => "SESS {$i}"]);
    }

    $html = $this->actingAs(companyAdminFor($company))->get(route('dashboard'))->getContent();

    expect(substr_count($html, 'data-alert="pending"'))->toBe(3)->and(substr_count($html, 'data-alert="session"'))->toBe(3)
        ->and(cardValue($html, 'pending'))->toBe(6)->and(cardValue($html, 'sessions'))->toBe(4);
});

it('marks a purchase as received only once and unmarks only a received one (REV7-05)', function () {
    $company = Company::factory()->create();
    dashWorld($company, 1);
    $admin = companyAdminFor($company);
    $purchase = Purchase::withoutGlobalScopes()->where('company_id', $company->id)->whereNull('received_at')->firstOrFail();
    $line = CommitmentNoteItem::withoutGlobalScopes()->findOrFail($purchase->commitment_note_item_id);
    $tender = Tender::withoutGlobalScopes()->findOrFail(CommitmentNote::withoutGlobalScopes()->findOrFail($line->commitment_note_id)->tender_id);

    $this->actingAs($admin)->delete(route('tenders.purchases.unreceived', [$tender, $line]))->assertRedirect();
    expect(AuditLog::query()->where('action', 'purchases.unreceived')->count())->toBe(0);

    $this->actingAs($admin)->patch(route('tenders.purchases.received', [$tender, $line]));
    $this->travel(2)->days();
    $this->actingAs($admin)->patch(route('tenders.purchases.received', [$tender, $line]));

    expect(Purchase::withoutGlobalScopes()->findOrFail($purchase->id)->received_at->toDateString())->toBe('2026-12-02')
        ->and(AuditLog::query()->where('action', 'purchases.received')->count())->toBe(1);
});

it('filters the commitments card by the chosen month and defaults to the current one', function () {
    $company = Company::factory()->create();
    $w = cadastrosFor($company, 'F');
    foreach (['2026-10-31' => '7.00', '2026-11-30' => '1.00', '2026-12-01' => '10.00', '2026-12-31' => '20.00'] as $date => $amount) {
        $tender = Tender::factory()->forPublicBody($w['publicBody'])->create();
        CommitmentNote::factory()->forTender($tender)->create(['issued_at' => $date, 'amount' => $amount]);
    }
    $admin = companyAdminFor($company);

    $default = $this->actingAs($admin)->get(route('dashboard'))->assertOk()->getContent();
    expect(cardValue($default, 'commitments'))->toBe(2)->and(card($default, 'commitments'))->toContain('R$ 30,00')
        ->and($default)->toContain('value="2026-12"');

    $november = $this->actingAs($admin)->get(route('dashboard', ['mes' => '2026-11']))->assertOk()->getContent();
    expect(cardValue($november, 'commitments'))->toBe(1)->and(card($november, 'commitments'))->toContain('R$ 1,00')
        ->and($november)->toContain('value="2026-11"');

    // Mês inválido ou fora da faixa cai no mês corrente, sem erro.
    foreach (['2026-13', 'abc', '1999-12', '2026-1-5'] as $bad) {
        $html = $this->actingAs($admin)->get(route('dashboard', ['mes' => $bad]))->assertOk()->getContent();
        expect(cardValue($html, 'commitments'))->toBe(2);
    }
});

it('shows the quote trend sparkline on the quotes card, built from the own company only', function () {
    $company = Company::factory()->create();
    dashWorld($company, 2, 'T');
    $html = test()->actingAs(companyAdminFor($company))->get(route('dashboard'))->assertOk()->getContent();

    expect($html)->toContain('aria-label="Solicitações nos últimos 14 dias"')
        ->and($html)->toMatch('/<polyline points="[0-9.]+,[0-9.]+ /');
});
