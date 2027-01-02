<?php

use App\Models\Company;
use App\Models\KanbanCard;
use App\Models\KanbanSubtask;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->board = kanbanBoardFor($this->company, ['Um', 'Dois', 'Três']);
    $this->member = memberFor($this->company);
    $this->outsider = memberFor($this->company);
    $this->actingAs(companyAdminFor($this->company));
    [$this->todo, $this->done] = $this->board->columns()->get()->all();
    $this->card = fn (string $title): KanbanCard => $this->board->cards()->where('title', $title)->firstOrFail();
    $this->titles = fn ($column) => $column->cards()->pluck('title')->all();
    $this->payload = fn (array $extra = []) => $extra + ['title' => 'Um', 'priority' => 'none', 'column' => $this->todo->uuid];
});

it('adds a card at the end of the column', function () {
    $this->post(route('kanban.cards.store', $this->board), ['title' => 'Quatro', 'column' => $this->todo->uuid])->assertRedirect(route('kanban.show', $this->board));
    $this->post(route('kanban.cards.store', $this->board), ['title' => '', 'column' => $this->todo->uuid])->assertSessionHasErrors('title');

    expect(($this->titles)($this->todo))->toBe(['Um', 'Dois', 'Três', 'Quatro']);
});

it('moves a card before another one and to the end', function () {
    $move = fn (string $title, $column, ?string $before) => $this->postJson(
        route('kanban.cards.move', [$this->board, ($this->card)($title)]),
        ['column' => $column->uuid, 'before' => $before === null ? null : ($this->card)($before)->uuid],
    )->assertNoContent();

    $move('Três', $this->todo, 'Um');
    expect(($this->titles)($this->todo))->toBe(['Três', 'Um', 'Dois']);

    $move('Três', $this->todo, null);
    expect(($this->titles)($this->todo))->toBe(['Um', 'Dois', 'Três']);

    $move('Dois', $this->done, null);
    $move('Um', $this->done, 'Dois');
    expect(($this->titles)($this->done))->toBe(['Um', 'Dois'])->and(($this->titles)($this->todo))->toBe(['Três']);
});

it('concludes a card in a done column and reopens it when it leaves', function () {
    $url = route('kanban.cards.move', [$this->board, ($this->card)('Um')]);

    $this->postJson($url, ['column' => $this->done->uuid]);
    expect(($this->card)('Um')->done_at)->not->toBeNull();

    $this->postJson($url, ['column' => $this->todo->uuid]);
    expect(($this->card)('Um')->done_at)->toBeNull();
});

it('updates the card, its assignees and its column together', function () {
    $this->put(route('kanban.cards.update', [$this->board, ($this->card)('Um')]), ($this->payload)([
        'title' => 'Um novo', 'description' => 'Texto', 'priority' => 'urgent', 'due_date' => '2027-02-01',
        'column' => $this->done->uuid, 'assignees' => [$this->member->uuid],
    ]))->assertSessionHasNoErrors();

    $card = ($this->card)('Um novo');
    expect($card->assignees->modelKeys())->toBe([$this->member->id])
        ->and($card->kanban_column_id)->toBe($this->done->id)
        ->and($card->done_at)->not->toBeNull()
        ->and($card->due_date->toDateString())->toBe('2027-02-01');
});

it('accepts as assignee only who can see a private board', function () {
    $this->board->update(['is_private' => true]);
    $this->board->members()->attach($this->member);
    $url = route('kanban.cards.update', [$this->board, ($this->card)('Um')]);

    $this->put($url, ($this->payload)(['assignees' => [$this->outsider->uuid]]))->assertSessionHasErrors('assignees.0');
    $this->put($url, ($this->payload)(['assignees' => [$this->member->uuid]]))->assertSessionHasNoErrors();
});

it('filters the board by my cards', function () {
    ($this->card)('Dois')->assignees()->attach($this->member);

    $this->actingAs($this->member)->get(route('kanban.show', [$this->board, 'mine' => 1]))->assertSee('>Dois</a>', false)->assertDontSee('>Três</a>', false);
});

it('counts a card as overdue only after the due day ends in the company timezone', function () {
    $card = ($this->card)('Um');
    $card->update(['due_date' => '2027-01-10']);

    // 01:00 UTC do dia 11 ainda é dia 10 em São Paulo.
    $this->travelTo(CarbonImmutable::parse('2027-01-11 01:00', 'UTC'));
    expect($card->isOverdue($this->company->today()))->toBeFalse();

    $this->travelTo(CarbonImmutable::parse('2027-01-11 04:00', 'UTC'));
    expect($card->isOverdue($this->company->today()))->toBeTrue();
    $this->get(route('kanban.index'))->assertSee('1 vencido');
});

it('adds, checks and removes subtasks', function () {
    $card = ($this->card)('Um');
    $this->post(route('kanban.subtasks.store', [$this->board, $card]), ['subtask_title' => 'Passo'])->assertSessionHasNoErrors();
    $subtask = KanbanSubtask::query()->firstOrFail();

    $this->post(route('kanban.subtasks.toggle', [$this->board, $card, $subtask]));
    expect($subtask->refresh()->done_at)->not->toBeNull();
    $this->post(route('kanban.subtasks.toggle', [$this->board, ($this->card)('Dois'), $subtask]))->assertNotFound();

    $this->delete(route('kanban.subtasks.destroy', [$this->board, $card, $subtask]));
    expect(KanbanSubtask::query()->count())->toBe(0);
});

it('keeps the history readable after the card is gone', function () {
    $card = ($this->card)('Um');
    $this->postJson(route('kanban.cards.move', [$this->board, $card]), ['column' => $this->done->uuid]);
    $this->delete(route('kanban.cards.destroy', [$this->board, $card]))->assertRedirect(route('kanban.show', $this->board));

    $this->get(route('kanban.activity', $this->board))
        ->assertSee('moveu "Um" de "A fazer" para "Concluído"')
        ->assertSee('excluiu "Um"');
});
