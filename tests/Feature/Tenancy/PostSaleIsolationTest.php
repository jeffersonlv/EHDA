<?php

use App\Enums\TenderItemResult;
use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Company;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Tender;
use App\Models\TenderItem;
use Database\Factories\CommitmentNoteFactory;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/*
| M5a — isolamento A × B (ADR-0003, plano 5.2) em TODAS as rotas de routes/post-sale.php, mais A × A'
| (dois editais da mesma empresa: nota de A' sob a URL de A => 404, SEC1-07).
*/

/**
 * Rota => [método, tipo de parâmetro].
 *
 * @return array<string, array{0: string, 1: string}>
 */
function m5RouteInventory(): array
{
    return [
        'tenders.results.show' => ['GET', 'tender'],
        'tenders.results.edit' => ['GET', 'tender'],
        'tenders.results.update' => ['PUT', 'tender'],
        'tenders.post-sale.show' => ['GET', 'tender'],
        'tenders.post-sale.export' => ['GET', 'tender'],
        'tenders.commitment-notes.create' => ['GET', 'tender'],
        'tenders.commitment-notes.store' => ['POST', 'tender'],
        'tenders.commitment-notes.edit' => ['GET', 'note'],
        'tenders.commitment-notes.update' => ['PUT', 'note'],
        'tenders.commitment-notes.destroy' => ['DELETE', 'note'],
        // A03b: anexo do empenho.
        'tenders.commitment-notes.attachment.download' => ['GET', 'note'],
        'tenders.commitment-notes.attachment.store' => ['POST', 'note'],
        'tenders.commitment-notes.attachment.destroy' => ['DELETE', 'note'],
    ];
}

function m5Url(string $name, Tender $tender, ?CommitmentNote $note = null): string
{
    return $note === null ? route($name, $tender) : route($name, [$tender, $note]);
}

beforeEach(function () {
    $this->companyA = Company::factory()->create(['name' => 'Alvorada Comércio']);
    $this->companyB = Company::factory()->create(['name' => 'Boa Vista Suprimentos']);
    $this->a = postSaleWorldFor($this->companyA, 'Alfa');
    $this->b = postSaleWorldFor($this->companyB, 'Bravo');
    // Segundo edital da mesma empresa A (A'), com item vencido e nota de empenho.
    $this->a2 = postSaleWorldFor($this->companyA, 'Alfa2');
    $this->noteA = CommitmentNoteFactory::new()->forTender($this->a['tender'])->create(['number' => 'NE-A']);
    CommitmentNoteItem::factory()->forNote($this->noteA)->create(['tender_item_id' => $this->a['won1']->id, 'quantity' => '10.000', 'unit_price' => '46.00']);
    $this->noteA2 = CommitmentNoteFactory::new()->forTender($this->a2['tender'])->create(['number' => 'NE-A2']);
    CommitmentNoteItem::factory()->forNote($this->noteA2)->create(['tender_item_id' => $this->a2['won1']->id, 'quantity' => '10.000', 'unit_price' => '46.00']);
    $this->noteB = CommitmentNoteFactory::new()->forTender($this->b['tender'])->create(['number' => 'NE-B']);
    CommitmentNoteItem::factory()->forNote($this->noteB)->create(['tender_item_id' => $this->b['won1']->id, 'quantity' => '10.000', 'unit_price' => '46.00']);
    $this->adminA = companyAdminFor($this->companyA);
    $this->needles = ['Bravo', 'Boa Vista', 'NE-B', $this->b['tender']->uuid, $this->b['won1']->uuid, $this->noteB->uuid, $this->b['product']->uuid];
});

it('lists every post-sale route of M5a in the isolation inventory', function () {
    $names = collect(Route::getRoutes()->getRoutes())->map->getName()
        ->filter(fn ($n) => is_string($n) && preg_match('/^tenders\.(results|post-sale|commitment-notes)\./', $n))->sort()->values()->all();

    expect($names)->toBe(collect(array_keys(m5RouteInventory()))->sort()->values()->all());
});

it('answers 404 on every route when the tender belongs to company B, leaving B data intact', function () {
    foreach (m5RouteInventory() as $name => [$method, $kind]) {
        $url = $kind === 'note' ? m5Url($name, $this->b['tender'], $this->noteB) : m5Url($name, $this->b['tender']);
        $body = ['items' => [['uuid' => $this->b['won1']->uuid, 'result' => 'lost']], 'number' => 'X', 'issued_at' => '2026-10-02'];

        $this->actingAs($this->adminA)->call($method, $url, $body)->assertNotFound();
        $this->actingAs($this->adminA)->json($method, $url, $body)->assertNotFound();
    }

    expect(CommitmentNote::withoutGlobalScopes()->where('company_id', $this->companyB->id)->count())->toBe(1)
        ->and(TenderItem::withoutGlobalScopes()->find($this->b['won1']->id)->result)->toBe(TenderItemResult::Won);
});

it('answers 404 for a note of B under a tender of A on every {commitmentNote} route (scopeBindings)', function () {
    foreach (m5RouteInventory() as $name => [$method, $kind]) {
        if ($kind !== 'note') {
            continue;
        }

        $this->actingAs($this->adminA)->call($method, m5Url($name, $this->a['tender'], $this->noteB), ['number' => 'X'])->assertNotFound();
    }

    expect(CommitmentNote::withoutGlobalScopes()->find($this->noteB->id))->not->toBeNull();
});

it('answers 404 for a note of another tender of the same company (A x A\') and leaves it intact', function () {
    foreach (m5RouteInventory() as $name => [$method, $kind]) {
        if ($kind !== 'note') {
            continue;
        }

        $this->actingAs($this->adminA)->call($method, m5Url($name, $this->a['tender'], $this->noteA2), ['number' => 'Invadida', 'issued_at' => '2026-10-02'])->assertNotFound();
    }

    expect($this->noteA2->fresh()->number)->toBe('NE-A2')->and(CommitmentNote::withoutGlobalScopes()->find($this->noteA2->id))->not->toBeNull();
});

it('never leaks company B in A pages', function () {
    foreach (['tenders.results.show', 'tenders.results.edit', 'tenders.post-sale.show', 'tenders.commitment-notes.create'] as $name) {
        $html = $this->actingAs($this->adminA)->get(route($name, $this->a['tender']))->assertOk()->getContent();

        foreach ($this->needles as $needle) {
            expect($html)->not->toContain($needle);
        }
    }
});

it('rejects an item of B or of another tender in the note body with the same error, without revealing it exists', function () {
    $own = $this->actingAs($this->adminA)->post(route('tenders.commitment-notes.store', $this->a['tender']), ['number' => 'N1', 'issued_at' => '2026-10-02', 'items' => [['tender_item' => $this->a['lost']->uuid, 'quantity' => '1', 'unit_price' => '1,00']]]);
    $foreign = $this->actingAs($this->adminA)->post(route('tenders.commitment-notes.store', $this->a['tender']), ['number' => 'N1', 'issued_at' => '2026-10-02', 'items' => [['tender_item' => $this->b['won1']->uuid, 'quantity' => '1', 'unit_price' => '1,00']]]);
    $sibling = $this->actingAs($this->adminA)->post(route('tenders.commitment-notes.store', $this->a['tender']), ['number' => 'N1', 'issued_at' => '2026-10-02', 'items' => [['tender_item' => $this->a2['won1']->uuid, 'quantity' => '1', 'unit_price' => '1,00']]]);

    foreach ([$own, $foreign, $sibling] as $response) {
        $response->assertSessionHasErrors('items.0.tender_item');
    }

    expect(session('errors')->first('items.0.tender_item'))->toBe(__('post_sale.validation.item_not_won'))
        ->and(CommitmentNote::withoutGlobalScopes()->where('number', 'N1')->count())->toBe(0);
});

it('rejects an item of B in the result body and does not change it', function () {
    $this->actingAs($this->adminA)->put(route('tenders.results.update', $this->a['tender']), ['items' => [['uuid' => $this->b['won1']->uuid, 'result' => 'lost']]])->assertSessionHasErrors('items.0.uuid');
    $this->actingAs($this->adminA)->put(route('tenders.results.update', $this->a['tender']), ['items' => [['uuid' => $this->a2['won1']->uuid, 'result' => 'lost']]])->assertSessionHasErrors('items.0.uuid');

    expect(TenderItem::withoutGlobalScopes()->find($this->b['won1']->id)->result)->toBe(TenderItemResult::Won)
        ->and(TenderItem::withoutGlobalScopes()->find($this->a2['won1']->id)->result)->toBe(TenderItemResult::Won);
});

it('does not count quantities of company B (or of another tender) toward the won quantity of A (R13)', function () {
    // Nota de B com a mesma quantidade 600: não conta para A.
    CommitmentNoteItem::factory()->forNote($this->noteB)->create(['tender_item_id' => $this->b['won2']->id, 'quantity' => '1200.000', 'unit_price' => '17.50']);

    $this->actingAs($this->adminA)->post(route('tenders.commitment-notes.store', $this->a['tender']), ['number' => 'N9', 'issued_at' => '2026-10-02', 'items' => [['tender_item' => $this->a['won2']->uuid, 'quantity' => '1200', 'unit_price' => '17,50']]])
        ->assertSessionHasNoErrors();
});

it('answers 404 on every route for the platform admin', function () {
    $admin = platformAdmin();

    foreach (m5RouteInventory() as $name => [$method, $kind]) {
        $url = $kind === 'note' ? m5Url($name, $this->a['tender'], $this->noteA) : m5Url($name, $this->a['tender']);

        $this->actingAs($admin)->call($method, $url, [])->assertNotFound();
    }
});

it('has company_id on every new table and BelongsToCompany on every new model', function () {
    foreach (['commitment_notes', 'commitment_note_items'] as $table) {
        expect(Schema::hasColumn($table, 'company_id'))->toBeTrue($table);
    }

    foreach ([CommitmentNote::class, CommitmentNoteItem::class] as $model) {
        expect(class_uses_recursive($model))->toContain(BelongsToCompany::class);
    }
});
