<?php

use App\Models\Company;
use App\Models\KanbanBoard;
use App\Models\KanbanColumn;

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->board = kanbanBoardFor($this->company, ['Um', 'Dois']);
    $this->member = memberFor($this->company);
    $this->admin = companyAdminFor($this->company);
    $this->actingAs($this->admin);
});

it('creates a board with the default columns and its members', function () {
    $this->post(route('kanban.store'), ['name' => 'Entregas', 'is_private' => 1, 'members' => [$this->member->uuid]])->assertSessionHasNoErrors();

    $board = KanbanBoard::query()->where('name', 'Entregas')->firstOrFail();

    expect($board->created_by)->toBe($this->admin->id)
        ->and($board->members->modelKeys())->toBe([$this->member->id])
        ->and($board->columns->pluck('is_done', 'name')->all())->toBe(['A fazer' => false, 'Em andamento' => false, 'Concluído' => true]);

    // Abrir para a empresa toda esquece os membros.
    $this->put(route('kanban.update', $board), ['name' => 'Entregas', 'is_private' => 0, 'members' => [$this->member->uuid]])->assertRedirect(route('kanban.show', $board));
    expect($board->members()->count())->toBe(0);
});

it('deletes a board with everything in it', function () {
    $this->delete(route('kanban.destroy', $this->board))->assertRedirect(route('kanban.index'));

    expect(KanbanBoard::query()->count())->toBe(0)->and(KanbanColumn::query()->count())->toBe(0);
});

it('creates, edits and reorders columns', function () {
    $this->post(route('kanban.columns.store', $this->board), ['name' => 'Revisão', 'tone' => 'warning', 'card_limit' => 1, 'is_done' => 0])->assertSessionHasNoErrors();
    $review = $this->board->columns()->where('name', 'Revisão')->firstOrFail();

    $this->post(route('kanban.columns.shift', [$this->board, $review]), ['direction' => 'left']);
    expect($this->board->columns()->pluck('name')->all())->toBe(['A fazer', 'Revisão', 'Concluído']);

    $this->post(route('kanban.columns.shift', [$this->board, $this->board->columns()->first()]), ['direction' => 'left']);
    expect($this->board->columns()->pluck('name')->all())->toBe(['A fazer', 'Revisão', 'Concluído']);

    $this->post(route('kanban.columns.store', $this->board), ['name' => '', 'tone' => 'pink', 'is_done' => 0])->assertSessionHasErrors(['name', 'tone']);
});

it('marks the cards of a column as done when the column starts to conclude them', function () {
    $column = $this->board->columns()->firstOrFail();
    $payload = ['name' => $column->name, 'tone' => 'neutral'];

    $this->put(route('kanban.columns.update', [$this->board, $column]), $payload + ['is_done' => 1]);
    expect($this->board->cards()->whereNull('done_at')->count())->toBe(0);

    $this->put(route('kanban.columns.update', [$this->board, $column]), $payload + ['is_done' => 0]);
    expect($this->board->cards()->whereNotNull('done_at')->count())->toBe(0);
});

it('refuses to delete a column that still has cards', function () {
    [$todo, $done] = $this->board->columns()->get()->all();

    $this->delete(route('kanban.columns.destroy', [$this->board, $todo]))->assertSessionHas('error');
    $this->delete(route('kanban.columns.destroy', [$this->board, $done]))->assertSessionHas('status');

    expect($this->board->columns()->pluck('name')->all())->toBe(['A fazer']);
});

it('renders every screen', function () {
    $column = $this->board->columns()->firstOrFail();
    $card = $this->board->cards()->firstOrFail();

    foreach ([
        route('kanban.index'), route('kanban.create'), route('kanban.show', $this->board), route('kanban.edit', $this->board),
        route('kanban.activity', $this->board), route('kanban.columns.index', $this->board), route('kanban.columns.create', $this->board),
        route('kanban.columns.edit', [$this->board, $column]), route('kanban.cards.show', [$this->board, $card]),
    ] as $url) {
        $this->get($url)->assertOk();
    }
});
