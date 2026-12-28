<?php

use App\Enums\TenderItemResult;
use App\Enums\TenderStatus;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Tender;
use App\Models\TenderItem;

/*
| M2 — cadastro de edital com itens (plano 5.6, D4) e lista/fila de pendentes (3.2).
*/

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->company->updateSettings(['timezone' => 'America/Sao_Paulo']);
    $this->publicBody = PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => 'Prefeitura de Nova Aurora']);
    $this->products = Product::factory()->count(3)->create(['company_id' => $this->company->id, 'unit' => 'Galão']);
    $this->admin = companyAdminFor($this->company);
});

function itemsOf(Tender $tender): array
{
    return TenderItem::withoutGlobalScopes()->where('tender_id', $tender->id)->orderBy('number')->get()
        ->map(fn ($i) => [$i->number, $i->product_id, $i->unit, $i->formattedQuantity()])->all();
}

it('creates a tender with 3 items, defaulting the unit to the product unit, as scheduled with created_by', function () {
    $this->actingAs($this->admin)->post(route('tenders.store'), tenderPayload($this->publicBody, $this->products->all()))
        ->assertSessionHasNoErrors()->assertRedirect();

    $tender = Tender::withoutGlobalScopes()->firstOrFail();

    expect($tender->status)->toBe(TenderStatus::Scheduled)
        ->and($tender->status_pending)->toBeFalse()
        ->and($tender->created_by)->toBe($this->admin->id)
        ->and($tender->company_id)->toBe($this->company->id)
        ->and($tender->public_body_id)->toBe($this->publicBody->id)
        ->and(itemsOf($tender))->toBe([
            [1, $this->products[0]->id, 'Galão', '10'],
            [2, $this->products[1]->id, 'Galão', '10'],
            [3, $this->products[2]->id, 'Galão', '10'],
        ]);
});

it('accepts a quantity with decimal comma and a custom unit', function () {
    $this->actingAs($this->admin)->post(route('tenders.store'), tenderPayload($this->publicBody, [
        ['number' => 7, 'product' => $this->products[0]->uuid, 'quantity' => '12,5', 'unit' => 'Caixa'],
        ['number' => 2, 'product' => $this->products[1]->uuid, 'quantity' => '2.000,25', 'unit' => ''],
    ]))->assertSessionHasNoErrors();

    $tender = Tender::withoutGlobalScopes()->firstOrFail();
    expect(itemsOf($tender))->toBe([
        [2, $this->products[1]->id, 'Galão', '2.000,25'],
        [7, $this->products[0]->id, 'Caixa', '12,5'],
    ]);
});

it('refuses zero or negative quantities with the prototype message', function (string $quantity) {
    $this->actingAs($this->admin)->post(route('tenders.store'), tenderPayload($this->publicBody, [
        ['number' => 1, 'product' => $this->products[0]->uuid, 'quantity' => $quantity],
    ]))->assertSessionHasErrors(['items.0.quantity' => 'A quantidade deve ser maior que zero.']);

    expect(Tender::withoutGlobalScopes()->count())->toBe(0);
})->with(['0', '-3', '0,000']);

it('requires at least one item and at most 300', function () {
    $this->actingAs($this->admin)->post(route('tenders.store'), tenderPayload($this->publicBody, []))->assertSessionHasErrors('items');

    $rows = collect(range(1, 301))->map(fn ($n) => ['number' => $n, 'product' => $this->products[0]->uuid, 'quantity' => '1'])->all();
    $this->actingAs($this->admin)->post(route('tenders.store'), tenderPayload($this->publicBody, $rows))->assertSessionHasErrors('items');

    expect(Tender::withoutGlobalScopes()->count())->toBe(0);
});

it('refuses a repeated item number', function () {
    $this->actingAs($this->admin)->post(route('tenders.store'), tenderPayload($this->publicBody, [
        ['number' => 1, 'product' => $this->products[0]->uuid, 'quantity' => '1'],
        ['number' => 1, 'product' => $this->products[1]->uuid, 'quantity' => '1'],
    ]))->assertSessionHasErrors('items.1.number');
});

it('refuses an empty unit when the product has none', function () {
    $noUnit = Product::factory()->create(['company_id' => $this->company->id, 'unit' => null]);

    $this->actingAs($this->admin)->post(route('tenders.store'), tenderPayload($this->publicBody, [
        ['number' => 1, 'product' => $noUnit->uuid, 'quantity' => '1', 'unit' => ''],
    ]))->assertSessionHasErrors('items.0.unit');
});

it('refuses a duplicated number for the same public body but accepts it for another one', function () {
    $other = PublicBody::factory()->create(['company_id' => $this->company->id]);
    $this->actingAs($this->admin)->post(route('tenders.store'), tenderPayload($this->publicBody, [$this->products[0]]))->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->post(route('tenders.store'), tenderPayload($this->publicBody, [$this->products[0]], ['number' => ' PE  045/2026 ']))
        ->assertSessionHasErrors('number');
    $this->actingAs($this->admin)->post(route('tenders.store'), tenderPayload($other, [$this->products[0]]))->assertSessionHasNoErrors();

    expect(Tender::withoutGlobalScopes()->count())->toBe(2);
});

it('edits a tender changing, creating, renumbering and removing items', function () {
    $this->actingAs($this->admin)->post(route('tenders.store'), tenderPayload($this->publicBody, $this->products->all()));
    $tender = Tender::withoutGlobalScopes()->firstOrFail();
    $items = TenderItem::withoutGlobalScopes()->where('tender_id', $tender->id)->orderBy('number')->get();

    $this->actingAs($this->admin)->put(route('tenders.update', $tender), tenderPayload($this->publicBody, [
        // Troca os números 1 e 2 entre si (unique(tender_id, number)) e muda a quantidade.
        ['uuid' => $items[0]->uuid, 'number' => 2, 'product' => $this->products[0]->uuid, 'quantity' => '5', 'unit' => 'Galão'],
        ['uuid' => $items[1]->uuid, 'number' => 1, 'product' => $this->products[2]->uuid, 'quantity' => '10', 'unit' => 'Galão'],
        ['number' => 9, 'product' => $this->products[1]->uuid, 'quantity' => '1', 'unit' => 'Caixa'],
    ]))->assertSessionHasNoErrors()->assertRedirect(route('tenders.show', $tender));

    expect(itemsOf($tender))->toBe([
        [1, $this->products[2]->id, 'Galão', '10'],
        [2, $this->products[0]->id, 'Galão', '5'],
        [9, $this->products[1]->id, 'Caixa', '1'],
    ])->and(TenderItem::withoutGlobalScopes()->whereKey($items[2]->id)->exists())->toBeFalse()
        ->and(AuditLog::where('action', 'tender_items.deleted')->count())->toBe(1)
        ->and(AuditLog::where('action', 'tender_items.updated')->count())->toBe(2);
});

it('refuses item uuids of another tender of the same company', function () {
    $other = tenderFor($this->company, 1);
    $this->actingAs($this->admin)->post(route('tenders.store'), tenderPayload($this->publicBody, [$this->products[0]]));
    $tender = Tender::withoutGlobalScopes()->where('public_body_id', $this->publicBody->id)->firstOrFail();
    $foreign = TenderItem::withoutGlobalScopes()->where('tender_id', $other->id)->firstOrFail();

    $this->actingAs($this->admin)->put(route('tenders.update', $tender), tenderPayload($this->publicBody, [
        ['uuid' => $foreign->uuid, 'number' => 1, 'product' => $this->products[0]->uuid, 'quantity' => '1'],
    ]))->assertSessionHasErrors('items.0.uuid');

    expect(TenderItem::withoutGlobalScopes()->find($foreign->id)->tender_id)->toBe($other->id);
});

it('refuses uuid on items when creating', function () {
    $this->actingAs($this->admin)->post(route('tenders.store'), tenderPayload($this->publicBody, [
        ['uuid' => fake()->uuid(), 'number' => 1, 'product' => $this->products[0]->uuid, 'quantity' => '1'],
    ]))->assertSessionHasErrors('items.0.uuid');
});

it('does not remove nor change an item with an informed result', function () {
    $tender = tenderFor($this->company, 0, ['session_at' => now()->subDays(3)->startOfHour(), 'status' => TenderStatus::Pending, 'status_pending' => true]);
    $locked = TenderItem::factory()->forTender($tender)->result(TenderItemResult::Won)->create(['number' => 1, 'product_id' => $this->products[0]->id, 'unit' => 'Galão', 'quantity' => '10']);
    $open = TenderItem::factory()->forTender($tender)->create(['number' => 2, 'product_id' => $this->products[1]->id]);
    $publicBody = PublicBody::withoutGlobalScopes()->findOrFail($tender->public_body_id);
    $base = ['public_body' => $publicBody->uuid, 'number' => $tender->number];

    // Remover o item travado.
    $this->actingAs($this->admin)->put(route('tenders.update', $tender), tenderPayload($publicBody, [
        ['uuid' => $open->uuid, 'number' => 2, 'product' => $this->products[1]->uuid, 'quantity' => '10'],
    ], $base + sameSession($tender)))->assertSessionHasErrors('items');

    // Mudar a quantidade do item travado.
    $this->actingAs($this->admin)->put(route('tenders.update', $tender), tenderPayload($publicBody, [
        ['uuid' => $locked->uuid, 'number' => 1, 'product' => $this->products[0]->uuid, 'quantity' => '11', 'unit' => 'Galão'],
        ['uuid' => $open->uuid, 'number' => 2, 'product' => $this->products[1]->uuid, 'quantity' => '10'],
    ], $base + sameSession($tender)))->assertSessionHasErrors('items.0.product');

    // Sem mudança nos campos travados: aceito.
    $this->actingAs($this->admin)->put(route('tenders.update', $tender), tenderPayload($publicBody, [
        ['uuid' => $locked->uuid, 'number' => 1, 'product' => $this->products[0]->uuid, 'quantity' => '10', 'unit' => 'Galão'],
        ['uuid' => $open->uuid, 'number' => 2, 'product' => $this->products[1]->uuid, 'quantity' => '3'],
    ], $base + sameSession($tender)))->assertSessionHasNoErrors();

    expect(TenderItem::withoutGlobalScopes()->find($locked->id)->formattedQuantity())->toBe('10')
        ->and(TenderItem::withoutGlobalScopes()->find($open->id)->formattedQuantity())->toBe('3');
});

it('finds tenders by number, object, public body name and UASG', function () {
    $other = PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => 'Hospital Regional']);
    Tender::factory()->forPublicBody($this->publicBody)->create(['number' => 'PE 045/2026', 'object' => 'Material de limpeza']);
    Tender::factory()->forPublicBody($other)->create(['number' => 'PE 097/2026', 'uasg' => '925590', 'object' => 'Higiene hospitalar']);

    foreach (['045/2026' => 'PE 045/2026', 'limpeza' => 'PE 045/2026', 'Hospital' => 'PE 097/2026', '925590' => 'PE 097/2026', '100%' => null] as $q => $expected) {
        $response = $this->actingAs($this->admin)->get(route('tenders.index', ['q' => $q]))->assertOk();

        foreach (['PE 045/2026', 'PE 097/2026'] as $number) {
            $number === $expected ? $response->assertSee($number) : $response->assertDontSee($number);
        }
    }
});

it('shows the queue with pending first, tab counters, the banner and the menu counter', function () {
    $body = $this->publicBody;
    Tender::factory()->forPublicBody($body)->scheduled(5)->create(['number' => 'PE 005/2026']);
    Tender::factory()->forPublicBody($body)->scheduled(2)->create(['number' => 'PE 002/2026']);
    Tender::factory()->forPublicBody($body)->pendingSession(3)->create(['number' => 'PE 103/2026']);
    Tender::factory()->forPublicBody($body)->pendingSession(6)->create(['number' => 'PE 106/2026']);
    $won = Tender::factory()->forPublicBody($body)->create(['number' => 'PE 900/2026', 'session_at' => now()->subDays(20), 'status' => TenderStatus::PartiallyWon]);
    TenderItem::factory()->forTender($won)->result(TenderItemResult::Won)->create(['number' => 1]);
    TenderItem::factory()->forTender($won)->result(TenderItemResult::Lost)->create(['number' => 2]);
    $challenged = Tender::factory()->forPublicBody($body)->create(['number' => 'PE 800/2026', 'session_at' => now()->subDays(30), 'status' => TenderStatus::Lost]);
    TenderItem::factory()->forTender($challenged)->result(TenderItemResult::Challenged)->create(['number' => 1]);

    $response = $this->actingAs($this->admin)->get(route('tenders.index'))->assertOk();

    $response->assertSeeInOrder(['PE 106/2026', 'PE 103/2026', 'PE 002/2026', 'PE 005/2026', 'PE 900/2026', 'PE 800/2026'])
        ->assertSee('2 editais com sessão encerrada aguardam o resultado dos itens.')
        ->assertSee('Venceu 1 de 2 itens')
        ->assertSee('1 venceu · 1 perdeu')
        ->assertSee('Impugnado')
        ->assertSee('Sessão em')
        ->assertSee('row-pending', false)
        ->assertSee('Mostrando 6 de 6 editais');

    $html = $response->getContent();
    expect($html)->toMatch('/Pendentes\s*<span class="pill-count">2<\/span>/')
        ->and($html)->toMatch('/Agendados\s*<span class="pill-count">2<\/span>/')
        ->and($html)->toMatch('/Com itens vencidos\s*<span class="pill-count">1<\/span>/')
        ->and($html)->toMatch('/Sem itens vencidos\s*<span class="pill-count">1<\/span>/')
        ->and($html)->toMatch('/Impugnados\s*<span class="pill-count">1<\/span>/')
        ->and($html)->toMatch('/<span class="nav-badge"[^>]*>\s*2\s*<\/span>/');

    $this->actingAs($this->admin)->get(route('tenders.index', ['tab' => 'pending']))
        ->assertSee('PE 106/2026')->assertSee('PE 103/2026')->assertDontSee('PE 002/2026')->assertDontSee('PE 900/2026');
    $this->actingAs($this->admin)->get(route('tenders.index', ['tab' => 'challenged']))
        ->assertSee('PE 800/2026')->assertDontSee('PE 900/2026');
    $this->actingAs($this->admin)->get(route('tenders.index', ['tab' => 'won']))
        ->assertSee('PE 900/2026')->assertDontSee('PE 800/2026');
});

it('keeps an old pending tender in the default period and hides old finished ones', function () {
    Tender::factory()->forPublicBody($this->publicBody)->pendingSession(200)->create(['number' => 'PE 001/2026']);
    Tender::factory()->forPublicBody($this->publicBody)->create(['number' => 'PE 002/2025', 'session_at' => now()->subDays(200), 'status' => TenderStatus::Lost]);

    $this->actingAs($this->admin)->get(route('tenders.index'))->assertSee('PE 001/2026')->assertDontSee('PE 002/2025');
    $this->actingAs($this->admin)->get(route('tenders.index', ['period' => 'all']))->assertSee('PE 002/2025');
});

it('paginates 20 per page keeping the query string', function () {
    Tender::factory()->count(21)->forPublicBody($this->publicBody)->create();

    $this->actingAs($this->admin)->get(route('tenders.index', ['q' => 'PE']))
        ->assertOk()
        ->assertSee('q=PE&amp;page=2', false);
});

it('validates the list filters', function () {
    $this->actingAs($this->admin)->get(route('tenders.index', ['tab' => 'x']))->assertSessionHasErrors('tab');
    $this->actingAs($this->admin)->get(route('tenders.index', ['period' => 'custom', 'from' => '2026-12-10', 'to' => '2026-12-01']))->assertSessionHasErrors('to');
    $this->actingAs($this->admin)->get(route('tenders.index', ['period' => 'custom', 'from' => '2020-01-01', 'to' => '2026-12-01']))->assertSessionHasErrors('to');
    $this->actingAs($this->admin)->get(route('tenders.index', ['public_body' => 'nope']))->assertSessionHasErrors('public_body');
});

it('shows the detail with data, items and summary', function () {
    $tender = tenderFor($this->company, 2, ['number' => 'PE 777/2026', 'portal' => 'BLL Compras', 'created_by' => $this->admin->id]);

    $this->actingAs($this->admin)->get(route('tenders.show', $tender))->assertOk()
        ->assertSee('PE 777/2026')
        ->assertSee('BLL Compras')
        ->assertSee('0 de 2 itens com resultado')
        ->assertSee('Itens (2)')
        ->assertSee('posição e valor após o resultado')
        ->assertSee($this->admin->name)
        ->assertSee('Dados e itens')
        ->assertSee('Esclarecimentos');
});

/**
 * Mesma data/hora já salva (no fuso da empresa), para editar sem mudar a sessão.
 *
 * @return array{session_date: string, session_time: string}
 */
function sameSession(Tender $tender): array
{
    $local = $tender->session_at->setTimezone($tender->company->timezone());

    return ['session_date' => $local->format('Y-m-d'), 'session_time' => $local->format('H:i')];
}

it('accepts an empty UASG (optional) and otherwise requires exactly 6 digits, stored trimmed', function (string $uasg, bool $ok) {
    $response = $this->actingAs($this->admin)->post(route('tenders.store'), tenderPayload($this->publicBody, [$this->products[0]], ['uasg' => $uasg]));

    $ok ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('uasg');
    expect(Tender::withoutGlobalScopes()->count())->toBe($ok ? 1 : 0);
})->with([
    'valid' => ['123456', true],
    'trimmed' => [' 654321 ', true],
    'five digits' => ['12345', false],
    'seven digits' => ['1234567', false],
    'letters' => ['12345a', false],
    'empty (optional)' => ['', true],
    'trailing newline (trimmed)' => ["160003\n", true],
    'internal space' => ['123 456', false],
    'unicode digits' => ['١٢٣٤٥٦', false],
]);

it('refuses a UASG sent as an array without a 500', function () {
    $response = $this->actingAs($this->admin)->post(route('tenders.store'), tenderPayload($this->publicBody, [$this->products[0]], ['uasg' => ['160010']]));

    $response->assertSessionHasErrors('uasg');
});

it('shows the UASG after the number in the form and as "PE 112/2026 · UASG 123456" in the header', function () {
    $tender = Tender::factory()->forPublicBody($this->publicBody)->create(['number' => 'PE 112/2026', 'uasg' => '123456']);

    $form = $this->actingAs($this->admin)->get(route('tenders.edit', $tender))->assertOk()->getContent();
    expect(strpos($form, 'name="uasg"'))->toBeGreaterThan(strpos($form, 'name="number"'))
        ->and($form)->toContain('value="123456"');

    $this->get(route('tenders.show', $tender))->assertSee('PE 112/2026 · UASG 123456');
});

it('searches by the tender UASG and no longer by the public body', function () {
    $mine = Tender::factory()->forPublicBody($this->publicBody)->create(['number' => 'PE 501/2026', 'uasg' => '445566']);
    $other = Tender::factory()->forPublicBody($this->publicBody)->create(['number' => 'PE 502/2026', 'uasg' => '778899']);

    $this->actingAs($this->admin)->get(route('tenders.index', ['q' => '445566']))->assertSee('PE 501/2026')->assertDontSee('PE 502/2026');
});
