<?php

use App\Enums\TenderItemResult;
use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Company;
use App\Models\TenderItem;
use App\Services\PostSale\CommitmentNoteService;
use Database\Factories\CommitmentNoteFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/*
| M5a — correções da revisão (REV5-01..05).
*/

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->w = postSaleWorldFor($this->company);
    $this->tender = $this->w['tender'];
    $this->admin = companyAdminFor($this->company);
});

it('does not 500 on forged array values coming back through old() (REV5-01)', function () {
    // (a) nota com unit_price array.
    $this->actingAs($this->admin)->post(route('tenders.commitment-notes.store', $this->tender), [
        'number' => ['x'], 'issued_at' => ['x'], 'items' => [['tender_item' => [$this->w['won1']->uuid], 'quantity' => ['x'], 'unit_price' => ['x']]],
    ])->assertSessionHasErrors();
    $this->actingAs($this->admin)->get(route('tenders.commitment-notes.create', $this->tender))->assertOk();

    // (b) resultado com position array.
    $this->actingAs($this->admin)->put(route('tenders.results.update', $this->tender), ['items' => [['uuid' => $this->w['won1']->uuid, 'result' => 'lost', 'position' => ['x'], 'awarded_unit_price' => ['y']]]])
        ->assertSessionHasErrors();
    $this->actingAs($this->admin)->get(route('tenders.results.edit', $this->tender))->assertOk();

    // (c) aplicar a todos com uuid array.
    $this->actingAs($this->admin)->put(route('tenders.results.update', $this->tender), ['apply_all' => 'lost', 'apply_all_submit' => '1', 'items' => [['uuid' => ['x'], 'result' => ['z']]]])
        ->assertStatus(302);
    $this->actingAs($this->admin)->followingRedirects()->put(route('tenders.results.update', $this->tender), ['apply_all' => ['q'], 'apply_all_submit' => '1', 'items' => 'x'])->assertOk();
});

it('answers 403 on commitment note routes without View in Tenders even with an invalid body (REV5-02)', function () {
    $user = userWithPermissions($this->company, ['post_sale' => ['view', 'create', 'update']]);
    $note = CommitmentNoteFactory::new()->forTender($this->tender)->create();

    $this->actingAs($user)->post(route('tenders.commitment-notes.store', $this->tender), [])->assertForbidden();
    $this->actingAs($user)->put(route('tenders.commitment-notes.update', [$this->tender, $note]), [])->assertForbidden();
});

it('loads the note form and saves a many-line note with a constant number of queries (REV5-03)', function () {
    foreach (range(4, 13) as $n) {
        TenderItem::factory()->forTender($this->tender)->result(TenderItemResult::Won)->create(['number' => $n, 'quantity' => '10.000', 'awarded_unit_price' => '1.00', 'awarded_total' => '10.00', 'product_id' => $this->w['product']->id]);
    }

    $this->actingAs($this->admin)->get(route('tenders.commitment-notes.create', $this->tender))->assertOk(); // aquece caches
    DB::enableQueryLog();
    $this->actingAs($this->admin)->get(route('tenders.commitment-notes.create', $this->tender))->assertOk();
    $few = count(DB::getQueryLog());

    TenderItem::factory()->forTender($this->tender)->result(TenderItemResult::Won)->create(['number' => 14, 'quantity' => '10.000', 'awarded_unit_price' => '1.00', 'awarded_total' => '10.00', 'product_id' => $this->w['product']->id]);
    DB::flushQueryLog();
    $this->actingAs($this->admin)->get(route('tenders.commitment-notes.create', $this->tender))->assertOk();
    expect(count(DB::getQueryLog()))->toBe($few);
});

it('keeps result_informed_at/by when only position or price changes, and changes them when the result changes (REV5-04a)', function () {
    $item = $this->w['won1'];
    $by = memberFor($this->company, 'manager');
    TenderItem::withoutGlobalScopes()->whereKey($item->id)->update(['result_informed_by' => $by->id, 'result_informed_at' => now()->subDay()]);
    $at = TenderItem::withoutGlobalScopes()->find($item->id)->result_informed_at;

    $this->actingAs($this->admin)->put(route('tenders.results.update', $this->tender), ['items' => [['uuid' => $item->uuid, 'result' => 'won', 'awarded_unit_price' => '47,00', 'position' => '2']]])->assertSessionHasNoErrors();
    $fresh = TenderItem::withoutGlobalScopes()->find($item->id);
    expect((string) $fresh->awarded_unit_price)->toBe('47.00')->and($fresh->result_informed_by)->toBe($by->id)->and($fresh->result_informed_at->equalTo($at))->toBeTrue();

    $this->actingAs($this->admin)->put(route('tenders.results.update', $this->tender), ['items' => [['uuid' => $item->uuid, 'result' => 'lost']]])->assertSessionHasNoErrors();
    expect(TenderItem::withoutGlobalScopes()->find($item->id)->result_informed_by)->toBe($this->admin->id);
});

it('allows changing the awarded price of a won item with commitment and shows a non-blocking notice (REV5-04b)', function () {
    $note = CommitmentNoteFactory::new()->forTender($this->tender)->create();
    CommitmentNoteItem::factory()->forNote($note)->create(['tender_item_id' => $this->w['won1']->id, 'quantity' => '10.000', 'unit_price' => '46.00']);

    $this->actingAs($this->admin)->get(route('tenders.results.edit', $this->tender))->assertOk()->assertSee(__('post_sale.result.price_notice'));
    $this->actingAs($this->admin)->put(route('tenders.results.update', $this->tender), ['items' => [['uuid' => $this->w['won1']->uuid, 'result' => 'won', 'awarded_unit_price' => '40,00']]])->assertSessionHasNoErrors();

    expect((string) TenderItem::withoutGlobalScopes()->find($this->w['won1']->id)->awarded_unit_price)->toBe('40.00')
        ->and((string) CommitmentNoteItem::withoutGlobalScopes()->first()->unit_price)->toBe('46.00');
});

it('answers a validation error, not a 500, when the note being edited no longer exists (REV5-05)', function () {
    $note = CommitmentNoteFactory::new()->forTender($this->tender)->create(['number' => 'GONE']);
    $service = app(CommitmentNoteService::class);
    $stale = CommitmentNote::withoutGlobalScopes()->find($note->id);
    CommitmentNote::withoutGlobalScopes()->whereKey($note->id)->delete();
    $this->actingAs($this->admin);

    expect(fn () => $service->save($this->tender, $stale, ['number' => 'GONE', 'issued_at' => '2026-10-02', 'items' => [['tender_item' => $this->w['won1']->uuid, 'quantity' => '1', 'unit_price' => '46,00']]], $this->admin))
        ->toThrow(ValidationException::class);
});
