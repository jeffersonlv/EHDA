<?php

use App\Enums\TenderItemResult;
use App\Enums\TenderStatus;
use App\Models\AuditLog;
use App\Models\CommitmentNoteItem;
use App\Models\Company;
use App\Models\Tender;
use App\Models\TenderItem;
use Database\Factories\CommitmentNoteFactory;

/*
| M5a — informar resultado por item (plano 2.6, 5.4).
*/

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->company->updateSettings(['timezone' => 'America/Sao_Paulo']);
    $this->w = postSaleWorldFor($this->company);
    $this->tender = $this->w['tender'];
    // Edital limpo: todos os itens pendentes, para informar pela tela.
    TenderItem::withoutGlobalScopes()->where('tender_id', $this->tender->id)->update(['result' => 'pending', 'position' => null, 'awarded_unit_price' => null, 'awarded_total' => null, 'result_informed_at' => null]);
    $this->admin = companyAdminFor($this->company);
});

function resultBody($test, array $rows): array
{
    $items = [$test->w['won1'], $test->w['won2'], $test->w['lost']];

    return ['items' => collect($rows)->map(fn ($row, $i) => ['uuid' => $items[$i]->uuid] + $row)->values()->all()];
}

function itemNow(TenderItem $item): TenderItem
{
    return TenderItem::withoutGlobalScopes()->findOrFail($item->id);
}

it('saves the result from the page: server total, status, informed fields and a single audit row', function () {
    $body = resultBody($this, [
        ['result' => 'won', 'awarded_unit_price' => '46,00', 'position' => ''],
        ['result' => 'won', 'awarded_unit_price' => '17,50', 'position' => '1', 'awarded_total' => '1,00'],
        ['result' => 'lost', 'position' => '2', 'awarded_unit_price' => '9,99'],
    ]);

    $this->actingAs($this->admin)->put(route('tenders.results.update', $this->tender), $body)
        ->assertRedirect(route('tenders.results.show', $this->tender))->assertSessionHas('status');

    $one = itemNow($this->w['won1']);
    expect($one->result)->toBe(TenderItemResult::Won)
        ->and($one->position)->toBe(1)
        ->and((string) $one->awarded_unit_price)->toBe('46.00')
        ->and((string) $one->awarded_total)->toBe('27600.00')
        ->and((string) itemNow($this->w['won2'])->awarded_total)->toBe('21000.00')
        ->and($one->result_informed_by)->toBe($this->admin->id)
        ->and($one->result_informed_at)->not->toBeNull();

    $lost = itemNow($this->w['lost']);
    expect($lost->position)->toBe(2)->and($lost->awarded_unit_price)->toBeNull()->and($lost->awarded_total)->toBeNull();

    expect(Tender::withoutGlobalScopes()->find($this->tender->id)->status)->toBe(TenderStatus::PartiallyWon);

    $logs = AuditLog::query()->where('company_id', $this->company->id)->get();
    expect($logs->where('action', 'tenders.results_informed'))->toHaveCount(1)
        ->and($logs->where('action', 'tenders.status_changed'))->toHaveCount(1)
        ->and($logs->where('action', 'tender_items.updated'))->toHaveCount(0)
        ->and($logs->firstWhere('action', 'tenders.results_informed')->meta['trigger'])->toBe('user')
        ->and($logs->firstWhere('action', 'tenders.results_informed')->meta['items'])->toHaveCount(3);
});

it('refuses to inform the result before the session and writes nothing', function () {
    $future = Tender::factory()->forPublicBody($this->w['publicBody'])->scheduled(5)->create(['number' => 'PE FUTURO/2026']);
    $item = TenderItem::factory()->forTender($future)->create(['number' => 1, 'product_id' => $this->w['product']->id]);

    $this->actingAs($this->admin)->get(route('tenders.results.edit', $future))->assertOk()->assertSee(__('post_sale.result.session_not_yet_title'))->assertDontSee('id="result-form"', false);

    $this->actingAs($this->admin)->put(route('tenders.results.update', $future), ['items' => [['uuid' => $item->uuid, 'result' => 'lost']]])
        ->assertSessionHasErrors('items');

    expect(itemNow($item)->result)->toBe(TenderItemResult::Pending);
});

it('requires the unit price for a won item and ignores fields that do not apply', function () {
    $this->actingAs($this->admin)->put(route('tenders.results.update', $this->tender), resultBody($this, [['result' => 'won', 'awarded_unit_price' => '']]))
        ->assertSessionHasErrors('items.0.awarded_unit_price');

    $this->actingAs($this->admin)->put(route('tenders.results.update', $this->tender), resultBody($this, [['result' => 'won', 'awarded_unit_price' => '0,00']]))
        ->assertSessionHasErrors('items.0.awarded_unit_price');

    $this->actingAs($this->admin)->put(route('tenders.results.update', $this->tender), resultBody($this, [['result' => 'won', 'awarded_unit_price' => '1,005']]))
        ->assertSessionHasErrors('items.0.awarded_unit_price');

    expect(itemNow($this->w['won1'])->result)->toBe(TenderItemResult::Pending);

    $this->actingAs($this->admin)->put(route('tenders.results.update', $this->tender), resultBody($this, [
        ['result' => 'disqualified', 'position' => '3', 'awarded_unit_price' => '5,00', 'awarded_total' => '10,00'],
    ]))->assertSessionHasNoErrors();

    $item = itemNow($this->w['won1']);
    expect($item->result)->toBe(TenderItemResult::Disqualified)->and($item->position)->toBeNull()->and($item->awarded_unit_price)->toBeNull()->and($item->awarded_total)->toBeNull();
});

it('answers a total over the column limit with a validation error, not an exception', function () {
    TenderItem::withoutGlobalScopes()->whereKey($this->w['won1']->id)->update(['quantity' => '9999999999.999']);

    $this->actingAs($this->admin)->put(route('tenders.results.update', $this->tender), resultBody($this, [['result' => 'won', 'awarded_unit_price' => '99999999,99']]))
        ->assertSessionHasErrors('items.0.awarded_unit_price');
});

it('clears everything when a result goes back to pending, and does not audit unchanged rows', function () {
    $won = resultBody($this, [['result' => 'won', 'awarded_unit_price' => '46,00'], ['result' => 'lost', 'position' => '2']]);
    $this->actingAs($this->admin)->put(route('tenders.results.update', $this->tender), $won)->assertSessionHasNoErrors();
    AuditLog::query()->delete();

    // Mesmo corpo: nada muda, nada é auditado.
    $this->actingAs($this->admin)->put(route('tenders.results.update', $this->tender), $won)->assertRedirect();
    expect(AuditLog::query()->count())->toBe(0);

    $this->actingAs($this->admin)->put(route('tenders.results.update', $this->tender), resultBody($this, [['result' => 'pending']]))->assertSessionHasNoErrors();
    $item = itemNow($this->w['won1']);
    expect($item->result)->toBe(TenderItemResult::Pending)->and($item->awarded_total)->toBeNull()->and($item->result_informed_at)->toBeNull()->and($item->result_informed_by)->toBeNull();
});

it('does not let a won item with a commitment note leave won, but lets price and position be corrected', function () {
    $this->actingAs($this->admin)->put(route('tenders.results.update', $this->tender), resultBody($this, [['result' => 'won', 'awarded_unit_price' => '46,00']]))->assertSessionHasNoErrors();
    $note = CommitmentNoteFactory::new()->forTender($this->tender)->create();
    CommitmentNoteItem::factory()->forNote($note)->create(['tender_item_id' => $this->w['won1']->id, 'quantity' => '100.000', 'unit_price' => '46.00']);

    $this->actingAs($this->admin)->put(route('tenders.results.update', $this->tender), resultBody($this, [['result' => 'lost', 'position' => '2']]))
        ->assertSessionHasErrors('items.0.result');
    expect(itemNow($this->w['won1'])->result)->toBe(TenderItemResult::Won);

    $this->actingAs($this->admin)->put(route('tenders.results.update', $this->tender), resultBody($this, [['result' => 'won', 'awarded_unit_price' => '45,50', 'position' => '2']]))->assertSessionHasNoErrors();
    expect((string) itemNow($this->w['won1'])->awarded_total)->toBe('27300.00')->and(itemNow($this->w['won1'])->position)->toBe(2);
});

it('applies a result to all items without JS by only redisplaying the page (nothing saved)', function () {
    $response = $this->actingAs($this->admin)->put(route('tenders.results.update', $this->tender), ['apply_all' => 'lost', 'apply_all_submit' => '1', 'items' => []]);
    $response->assertRedirect(route('tenders.results.edit', $this->tender));

    expect(TenderItem::withoutGlobalScopes()->where('tender_id', $this->tender->id)->where('result', '!=', 'pending')->count())->toBe(0);

    $page = $this->actingAs($this->admin)->followingRedirects()->put(route('tenders.results.update', $this->tender), ['apply_all' => 'lost', 'apply_all_submit' => '1']);
    expect(substr_count($page->getContent(), 'value="lost" selected'))->toBe(3);
});

it('derives the tender status for each combination saved through the screen', function (array $results, TenderStatus $expected) {
    $rows = collect($results)->map(fn ($r) => $r === 'won' ? ['result' => 'won', 'awarded_unit_price' => '10,00'] : ['result' => $r])->all();
    $this->actingAs($this->admin)->put(route('tenders.results.update', $this->tender), resultBody($this, $rows))->assertSessionHasNoErrors();

    expect(Tender::withoutGlobalScopes()->find($this->tender->id)->status)->toBe($expected);
})->with([
    'all won' => [['won', 'won', 'won'], TenderStatus::Won],
    'won and lost' => [['won', 'lost', 'lost'], TenderStatus::PartiallyWon],
    'all lost' => [['lost', 'lost', 'lost'], TenderStatus::Lost],
    'all challenged' => [['challenged', 'challenged', 'challenged'], TenderStatus::Lost],
    'lost, disqualified, ineligible' => [['lost', 'disqualified', 'ineligible'], TenderStatus::Lost],
    'won and pending after the session' => [['won', 'pending', 'pending'], TenderStatus::Pending],
]);

it('keeps a locked item from changing quantity even by rounding, but accepts the same value written differently (REV2-03)', function () {
    $this->actingAs($this->admin)->put(route('tenders.results.update', $this->tender), resultBody($this, [['result' => 'won', 'awarded_unit_price' => '46,00']]))->assertSessionHasNoErrors();
    TenderItem::withoutGlobalScopes()->whereKey($this->w['won1']->id)->update(['quantity' => '12.500']);
    $local = $this->tender->localSessionAt($this->company);
    $item = fn (string $quantity) => ['uuid' => $this->w['won1']->uuid, 'number' => 1, 'product' => $this->w['won1']->product->uuid, 'quantity' => $quantity, 'unit' => 'Caixa'];
    $others = [
        ['uuid' => $this->w['won2']->uuid, 'number' => 2, 'product' => $this->w['won2']->product->uuid, 'quantity' => '1200', 'unit' => 'Caixa'],
        ['uuid' => $this->w['lost']->uuid, 'number' => 3, 'product' => $this->w['lost']->product->uuid, 'quantity' => '50', 'unit' => 'Caixa'],
    ];
    $payload = fn (string $quantity) => tenderPayload($this->w['publicBody'], [$item($quantity), ...$others], [
        'number' => $this->tender->number, 'session_date' => $local->format('Y-m-d'), 'session_time' => $local->format('H:i'), 'confirm_past_session' => '1',
    ]);

    $this->actingAs($this->admin)->put(route('tenders.update', $this->tender), $payload('12,501'))->assertSessionHasErrors('items.0.product');
    $this->actingAs($this->admin)->put(route('tenders.update', $this->tender), $payload('12,50'))->assertSessionHasNoErrors();
    expect(itemNow($this->w['won1'])->formattedQuantity())->toBe('12,5');
});

it('shows the Result tab with the summary and the history from the audit log', function () {
    $this->actingAs($this->admin)->put(route('tenders.results.update', $this->tender), resultBody($this, [['result' => 'won', 'awarded_unit_price' => '46,00'], ['result' => 'lost'], ['result' => 'lost']]))->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->get(route('tenders.results.show', $this->tender))->assertOk()
        ->assertSee('R$ 27.600,00')->assertSee(__('post_sale.history.title'))
        ->assertSee('Resultado informado: 3 itens alterados')->assertSee(__('tenders.nav.post_sale'));
});
