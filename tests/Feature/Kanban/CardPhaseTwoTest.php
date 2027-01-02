<?php

use App\Enums\KanbanCardColor;
use App\Models\Company;
use App\Models\KanbanCard;
use App\Services\Kanban\CardService;

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->board = kanbanBoardFor($this->company, ['Um', 'Dois']);
    $this->admin = companyAdminFor($this->company);
    $this->actingAs($this->admin);
    [$this->todo, $this->done] = $this->board->columns()->get()->all();
    $this->card = fn (string $title): KanbanCard => $this->board->cards()->where('title', $title)->firstOrFail();
});

it('keeps the card color independent of the priority', function () {
    $card = ($this->card)('Um');

    $this->put(route('kanban.cards.update', [$this->board, $card]), [
        'title' => 'Um', 'priority' => 'urgent', 'color' => 'blue', 'column' => $this->todo->uuid,
    ])->assertSessionHasNoErrors();

    $card->refresh();
    expect($card->color)->toBe(KanbanCardColor::Blue)->and($card->priority->value)->toBe('urgent');

    $this->put(route('kanban.cards.update', [$this->board, $card]), [
        'title' => 'Um', 'priority' => 'urgent', 'color' => '', 'column' => $this->todo->uuid,
    ])->assertSessionHasNoErrors();
    expect($card->refresh()->color)->toBeNull();

    $this->put(route('kanban.cards.update', [$this->board, $card]), [
        'title' => 'Um', 'priority' => 'urgent', 'color' => 'teal', 'column' => $this->todo->uuid,
    ])->assertSessionHasErrors('color');
});

it('refuses to add or move a card into a full column and allows moving within it', function () {
    $this->todo->update(['card_limit' => 2]);
    $dois = ($this->card)('Dois');

    $this->postJson(route('kanban.cards.move', [$this->board, ($this->card)('Um')]), ['column' => $this->done->uuid])->assertNoContent();
    $this->post(route('kanban.cards.store', $this->board), ['title' => 'Novo', 'column' => $this->todo->uuid]);
    $this->post(route('kanban.cards.store', $this->board), ['title' => 'Sobra', 'column' => $this->todo->uuid])
        ->assertSessionHasErrors('column');

    $this->postJson(route('kanban.cards.move', [$this->board, ($this->card)('Um')]), ['column' => $this->todo->uuid])
        ->assertStatus(422);

    // Reordenar dentro da coluna cheia continua permitido.
    $this->postJson(route('kanban.cards.move', [$this->board, $dois]), ['column' => $this->todo->uuid])->assertNoContent();
    expect($this->todo->cards()->count())->toBe(2);
});

it('does not count archived cards against the limit', function () {
    $this->todo->update(['card_limit' => 2]);
    $this->put(route('kanban.cards.update', [$this->board, ($this->card)('Um')]), ['title' => 'Um', 'priority' => 'none', 'column' => $this->todo->uuid]);
    $this->post(route('kanban.cards.archive', [$this->board, ($this->card)('Dois')]));

    $this->post(route('kanban.cards.store', $this->board), ['title' => 'Cabe', 'column' => $this->todo->uuid])->assertSessionHasNoErrors();
    expect($this->todo->cards()->count())->toBe(3);
});

it('hides archived cards from the board and restores them', function () {
    $card = ($this->card)('Um');

    $this->post(route('kanban.cards.archive', [$this->board, $card]))->assertRedirect(route('kanban.cards.show', [$this->board, $card]));
    expect($card->refresh()->archived_at)->not->toBeNull();

    $this->get(route('kanban.show', $this->board))->assertOk()->assertDontSee('data-kanban-card="'.$card->uuid.'"', false);
    $this->get(route('kanban.cards.show', [$this->board, $card]))->assertOk()->assertSee(__('kanban.cards.archived'));

    $this->post(route('kanban.cards.restore', [$this->board, $card]));
    expect($card->refresh()->archived_at)->toBeNull();
    $this->get(route('kanban.show', $this->board))->assertSee('data-kanban-card="'.$card->uuid.'"', false);
});

it('duplicates a card with its assignees and open subtasks, at the end of the column', function () {
    $card = ($this->card)('Um');
    $card->update(['color' => 'green', 'priority' => 'high']);
    $card->subtasks()->create(['title' => 'Passo 1'])->forceFill(['done_at' => now()])->save();
    $card->assignees()->sync([$this->admin->id]);

    $this->post(route('kanban.cards.duplicate', [$this->board, $card]))->assertSessionHasNoErrors();

    $copy = $this->board->cards()->where('title', 'Um (cópia)')->firstOrFail();
    expect($copy->color)->toBe(KanbanCardColor::Green)
        ->and($copy->priority->value)->toBe('high')
        ->and($copy->assignees->pluck('id')->all())->toBe([$this->admin->id])
        ->and($copy->subtasks()->count())->toBe(1)
        ->and($copy->subtasks()->first()->done_at)->toBeNull()
        ->and($copy->position)->toBeGreaterThan($card->position);
});

it('refuses to duplicate into a full column', function () {
    $this->todo->update(['card_limit' => 2]);

    $this->post(route('kanban.cards.duplicate', [$this->board, ($this->card)('Um')]))->assertSessionHasErrors('column');
    expect($this->todo->cards()->count())->toBe(2);
});

it('answers 404 for archive, restore and duplicate of a card from another company', function () {
    auth()->logout();
    $otherAdmin = companyAdminFor(Company::factory()->create());
    $this->actingAs($otherAdmin);
    $other = kanbanBoardFor($otherAdmin->company, ['Alheio']);
    $foreignCard = app(CardService::class)->create($other, $other->columns()->first(), ['title' => 'Alheio'], $otherAdmin);
    $this->actingAs($this->admin);

    $this->post(route('kanban.cards.archive', [$other, $foreignCard]))->assertNotFound();
    $this->post(route('kanban.cards.restore', [$other, $foreignCard]))->assertNotFound();
    $this->post(route('kanban.cards.duplicate', [$other, $foreignCard]))->assertNotFound();
    expect($foreignCard->refresh()->archived_at)->toBeNull();
});

it('shows the subtask progress on the board card', function () {
    $card = ($this->card)('Um');
    $card->subtasks()->create(['title' => 'a'])->forceFill(['done_at' => now()])->save();
    $card->subtasks()->create(['title' => 'b']);

    $this->get(route('kanban.show', $this->board))->assertOk()->assertSee('1 de 2 subtarefas', false)->assertSee('kanban-progress', false);
});

it('shows each subtask with its checkbox on the board card and toggles it from the board', function () {
    $card = ($this->card)('Um');
    $subtask = $card->subtasks()->create(['title' => 'Enviar proposta']);

    $this->get(route('kanban.show', $this->board))
        ->assertOk()
        ->assertSee('Enviar proposta')
        ->assertSee(route('kanban.subtasks.toggle', [$this->board, $card, $subtask]), false)
        ->assertSee('role="checkbox"', false);

    $this->post(route('kanban.subtasks.toggle', [$this->board, $card, $subtask]), ['from' => 'board'])
        ->assertRedirect(route('kanban.show', $this->board));
    expect($subtask->refresh()->done_at)->not->toBeNull();

    $this->post(route('kanban.subtasks.toggle', [$this->board, $card, $subtask]))
        ->assertRedirect(route('kanban.cards.show', [$this->board, $card]));
    expect($subtask->refresh()->done_at)->toBeNull();
});

it('moves a card to another column from the board menu and returns to the board', function () {
    $card = ($this->card)('Um');

    $this->get(route('kanban.show', $this->board))
        ->assertOk()
        ->assertSee(route('kanban.cards.move', [$this->board, $card]), false)
        ->assertSee('kanban-move-option', false);

    $this->post(route('kanban.cards.move', [$this->board, $card]), ['column' => $this->done->uuid, 'from' => 'board'])
        ->assertRedirect(route('kanban.show', $this->board));
    expect($card->refresh()->kanban_column_id)->toBe($this->done->id)->and($card->done_at)->not->toBeNull();
});

it('does not offer the board move menu to someone who cannot edit the board', function () {
    $viewer = userWithPermissions($this->company, ['kanban' => ['view']]);

    $this->actingAs($viewer)->get(route('kanban.show', $this->board))->assertOk()->assertDontSee('kanban-move-option', false);
});
