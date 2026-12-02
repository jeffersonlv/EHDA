<?php

use App\Enums\TenderItemResult;
use App\Models\AuditLog;
use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Company;
use App\Models\Tender;
use App\Models\TenderItem;
use Illuminate\Database\QueryException;

/*
| M5a — nota de empenho com itens (plano 2.7, 5.4). Mundo: PE 112 do protótipo (600 × 46,00 e 1.200 × 17,50 vencidos; item 3 perdeu).
*/

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->w = postSaleWorldFor($this->company);
    $this->tender = $this->w['tender'];
    $this->admin = companyAdminFor($this->company);
});

function noteBody($test, array $lines, array $overrides = []): array
{
    return array_merge([
        'number' => '2026NE000873',
        'issued_at' => '2026-10-02',
        'items' => collect($lines)->map(fn ($line) => ['tender_item' => $line[0]->uuid, 'quantity' => $line[1], 'unit_price' => $line[2]])->all(),
    ], $overrides);
}

function storeNote($test, array $body)
{
    return $test->actingAs($test->admin)->post(route('tenders.commitment-notes.store', $test->tender), $body);
}

it('registers the prototype commitment note with a server-calculated amount and one audit row for the lines', function () {
    storeNote($this, noteBody($this, [[$this->w['won1'], '600', '46,00'], [$this->w['won2'], '1.200,000', '17,50']], ['amount' => '1,00']))
        ->assertRedirect(route('tenders.post-sale.show', $this->tender))->assertSessionHas('status')->assertSessionMissing('warning');

    $note = CommitmentNote::withoutGlobalScopes()->firstOrFail();
    expect((string) $note->amount)->toBe('48600.00')
        ->and($note->tender_id)->toBe($this->tender->id)->and($note->company_id)->toBe($this->company->id)
        ->and($note->created_by)->toBe($this->admin->id)
        ->and($note->items)->toHaveCount(2)
        ->and($note->items->map->saleCents()->all())->toBe([2_760_000, 2_100_000]);

    $logs = AuditLog::query()->where('company_id', $this->company->id)->get();
    expect($logs->where('action', 'commitment_notes.created'))->toHaveCount(1)
        ->and($logs->where('action', 'commitment_notes.items_synced'))->toHaveCount(1);

    $this->actingAs($this->admin)->get(route('tenders.post-sale.show', $this->tender))->assertOk()
        ->assertSee('2026NE000873')->assertSee('R$ 48.600,00')->assertSee('R$ 27.600,00');
});

it('accepts only won items of this tender', function () {
    $other = Tender::factory()->forPublicBody($this->w['publicBody'])->pendingSession()->create(['number' => 'PE OUTRO/2026']);
    $foreignWon = TenderItem::factory()->forTender($other)->result(TenderItemResult::Won)->create(['number' => 1, 'product_id' => $this->w['product']->id, 'quantity' => '10.000']);

    storeNote($this, noteBody($this, [[$this->w['lost'], '1', '1,00']]))->assertSessionHasErrors('items.0.tender_item');
    storeNote($this, noteBody($this, [[$foreignWon, '1', '1,00']]))->assertSessionHasErrors('items.0.tender_item');
    storeNote($this, noteBody($this, [[$this->w['won1'], '1', '1,00'], [$this->w['won1'], '2', '1,00']]))->assertSessionHasErrors('items.1.tender_item');

    expect(CommitmentNote::withoutGlobalScopes()->count())->toBe(0);
});

it('accumulates quantities across notes up to the won quantity (R13) and allows several notes for the same item', function () {
    storeNote($this, noteBody($this, [[$this->w['won1'], '400', '46,00']], ['number' => 'NE-1']))->assertSessionHasNoErrors();
    storeNote($this, noteBody($this, [[$this->w['won1'], '200', '46,00']], ['number' => 'NE-2']))->assertSessionHasNoErrors();

    // Soma = 600: um milésimo a mais estoura.
    $response = storeNote($this, noteBody($this, [[$this->w['won1'], '0,001', '46,00']], ['number' => 'NE-3']));
    $response->assertSessionHasErrors('items.0.quantity');
    expect(session('errors')->first('items.0.quantity'))->toContain('restam 0')->toContain('vencidas 600');

    expect(CommitmentNote::withoutGlobalScopes()->count())->toBe(2);

    // Mais de 3 casas e quantidade zero: erro de validação.
    storeNote($this, noteBody($this, [[$this->w['won2'], '1,0005', '1,00']], ['number' => 'NE-4']))->assertSessionHasErrors('items.0.quantity');
    storeNote($this, noteBody($this, [[$this->w['won2'], '0', '1,00']], ['number' => 'NE-4']))->assertSessionHasErrors('items.0.quantity');
});

it('takes the line being edited out of the sum', function () {
    storeNote($this, noteBody($this, [[$this->w['won1'], '350', '46,00']], ['number' => 'A']))->assertSessionHasNoErrors();
    storeNote($this, noteBody($this, [[$this->w['won1'], '250', '46,00']], ['number' => 'B']))->assertSessionHasNoErrors();
    $a = CommitmentNote::withoutGlobalScopes()->where('number', 'A')->firstOrFail();

    $this->actingAs($this->admin)->put(route('tenders.commitment-notes.update', [$this->tender, $a]), noteBody($this, [[$this->w['won1'], '351', '46,00']], ['number' => 'A']))
        ->assertSessionHasErrors('items.0.quantity');
    $this->actingAs($this->admin)->put(route('tenders.commitment-notes.update', [$this->tender, $a]), noteBody($this, [[$this->w['won1'], '350', '45,00']], ['number' => 'A']))
        ->assertRedirect()->assertSessionHas('warning');

    expect((string) $a->fresh()->amount)->toBe('15750.00');
});

it('keeps the note number unique per tender, but the same number is fine in another tender', function () {
    storeNote($this, noteBody($this, [[$this->w['won1'], '1', '46,00']]))->assertSessionHasNoErrors();
    storeNote($this, noteBody($this, [[$this->w['won1'], '1', '46,00']]))->assertSessionHasErrors('number');

    $other = Tender::factory()->forPublicBody($this->w['publicBody'])->pendingSession()->create(['number' => 'PE OUTRO/2026']);
    $item = TenderItem::factory()->forTender($other)->result(TenderItemResult::Won)->create(['number' => 1, 'product_id' => $this->w['product']->id, 'quantity' => '10.000', 'awarded_unit_price' => '5.00', 'awarded_total' => '50.00']);

    $this->actingAs($this->admin)->post(route('tenders.commitment-notes.store', $other), noteBody($this, [[$item, '1', '5,00']]))->assertSessionHasNoErrors();
    expect(CommitmentNote::withoutGlobalScopes()->count())->toBe(2);
});

it('warns when the unit price differs from the awarded price without blocking', function () {
    storeNote($this, noteBody($this, [[$this->w['won1'], '10', '47,00']]))->assertRedirect()->assertSessionHas('warning');
    expect(CommitmentNote::withoutGlobalScopes()->count())->toBe(1);
});

it('rejects values that are zero or over the column limit', function () {
    storeNote($this, noteBody($this, [[$this->w['won1'], '0,001', '0,01']]))->assertSessionHasErrors('items.0.unit_price');

    TenderItem::withoutGlobalScopes()->whereKey($this->w['won1']->id)->update(['quantity' => '9999999999.999']);
    storeNote($this, noteBody($this, [[$this->w['won1'], '9999999999,999', '99999999,99']]))->assertSessionHasErrors('items.0.unit_price');
    expect(CommitmentNote::withoutGlobalScopes()->count())->toBe(0);
});

it('blocks the post-sale screen and the note form without a won item, but still shows the screen (200)', function () {
    TenderItem::withoutGlobalScopes()->where('tender_id', $this->tender->id)->update(['result' => 'lost']);

    $this->actingAs($this->admin)->get(route('tenders.post-sale.show', $this->tender))->assertOk()
        ->assertSee(__('post_sale.blocked.title'))->assertSee(__('post_sale.blocked.cta'))->assertSee('Resultado dos itens (0 de 3 vencidos)');

    storeNote($this, noteBody($this, [[$this->w['won1'], '1', '1,00']]))->assertSessionHasErrors('items');
    expect(CommitmentNote::withoutGlobalScopes()->count())->toBe(0);

    // Corrigindo um item para "Venceu", a tela libera.
    TenderItem::withoutGlobalScopes()->whereKey($this->w['won1']->id)->update(['result' => 'won', 'awarded_unit_price' => '46.00']);
    $this->actingAs($this->admin)->get(route('tenders.post-sale.show', $this->tender))->assertOk()->assertDontSee(__('post_sale.blocked.title'))->assertSee(__('post_sale.flow.step_note'));
});

it('blocks tender deletion and item removal and leaves the item won while a note exists, and deletes the note freely', function () {
    storeNote($this, noteBody($this, [[$this->w['won1'], '10', '46,00']]))->assertSessionHasNoErrors();
    $note = CommitmentNote::withoutGlobalScopes()->firstOrFail();

    expect($this->tender->deletionBlockers())->toContain('Edital com 1 nota de empenho.');
    $this->actingAs($this->admin)->delete(route('tenders.destroy', $this->tender))->assertSessionHas('error');
    expect(Tender::withoutGlobalScopes()->find($this->tender->id))->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'tenders.delete_blocked')->exists())->toBeTrue();

    // A FK restrict é a rede de segurança.
    expect(fn () => TenderItem::withoutGlobalScopes()->whereKey($this->w['won1']->id)->delete())->toThrow(QueryException::class);

    $this->actingAs($this->admin)->delete(route('tenders.commitment-notes.destroy', [$this->tender, $note]))->assertRedirect(route('tenders.post-sale.show', $this->tender));
    expect(CommitmentNote::withoutGlobalScopes()->count())->toBe(0)->and(CommitmentNoteItem::withoutGlobalScopes()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'commitment_notes.deleted')->exists())->toBeTrue();
});

it('refuses to remove an item with a commitment line through the tender form with the specific message', function () {
    storeNote($this, noteBody($this, [[$this->w['won1'], '10', '46,00']]))->assertSessionHasNoErrors();
    $local = $this->tender->localSessionAt($this->company);

    $this->actingAs($this->admin)->put(route('tenders.update', $this->tender), tenderPayload($this->w['publicBody'], [
        ['uuid' => $this->w['won2']->uuid, 'number' => 2, 'product' => $this->w['won2']->product->uuid, 'quantity' => '1200', 'unit' => 'Caixa'],
    ], ['number' => $this->tender->number, 'session_date' => $local->format('Y-m-d'), 'session_time' => $local->format('H:i'), 'confirm_past_session' => '1']))
        ->assertSessionHasErrors('items');

    expect(session('errors')->first('items'))->toContain('nota de empenho');
});

it('never exceeds the won quantity when two saves run in sequence (second one fails)', function () {
    storeNote($this, noteBody($this, [[$this->w['won2'], '1000', '17,50']], ['number' => 'S1']))->assertSessionHasNoErrors();
    storeNote($this, noteBody($this, [[$this->w['won2'], '201', '17,50']], ['number' => 'S2']))->assertSessionHasErrors('items.0.quantity');
    storeNote($this, noteBody($this, [[$this->w['won2'], '200', '17,50']], ['number' => 'S2']))->assertSessionHasNoErrors();

    expect(CommitmentNoteItem::withoutGlobalScopes()->where('tender_item_id', $this->w['won2']->id)->sum('quantity'))->toEqual(1200);
});

it('renders the note form pre-filled with one line per won item and the server-side totals', function () {
    $this->actingAs($this->admin)->get(route('tenders.commitment-notes.create', $this->tender))->assertOk()
        ->assertSee('value="600"', false)->assertSee('value="46,00"', false)->assertSee('R$ 48.600,00')
        ->assertSee('x-data="commitmentItems"', false)->assertDontSee('style=', false);
});
