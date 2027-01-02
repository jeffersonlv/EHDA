<?php

namespace App\Services\Kanban;

use App\Models\KanbanBoard;
use App\Models\KanbanCard;
use App\Models\KanbanColumn;
use App\Models\User;
use App\Services\DeletionGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cartões do Kanban (ADR-0030). Único lugar que grava coluna, posição e conclusão.
 */
class CardService
{
    public function __construct(private readonly KanbanHistory $history, private readonly DeletionGuard $guard) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(KanbanBoard $board, KanbanColumn $column, array $data, User $user): KanbanCard
    {
        return DB::transaction(function () use ($board, $column, $data, $user) {
            $this->lock($column);
            $this->assertRoom($column, null);

            $card = new KanbanCard($data);
            $card->forceFill([
                'company_id' => $board->company_id,
                'kanban_board_id' => $board->getKey(),
                'kanban_column_id' => $column->getKey(),
                'created_by' => $user->getKey(),
                'position' => (int) $column->cards()->max('position') + 1,
                'done_at' => $column->is_done ? now() : null,
            ])->save();
            $this->history->record($board, $user, 'card_created', ['card' => $card->title, 'column' => $column->name]);

            return $card;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $assigneeIds
     */
    public function update(KanbanBoard $board, KanbanCard $card, array $data, array $assigneeIds, KanbanColumn $column, User $user): void
    {
        DB::transaction(function () use ($board, $card, $data, $assigneeIds, $column, $user) {
            $card->update($data);
            $synced = $card->assignees()->sync($assigneeIds);

            if ($card->wasChanged() || array_filter($synced) !== []) {
                $this->history->record($board, $user, 'card_updated', ['card' => $card->title]);
            }

            if (! $column->is($card->column)) {
                $this->move($board, $card, $column, null, $user);
            }
        });
    }

    /**
     * Põe o cartão antes de $before (ou no fim). Usar o vizinho, e não um número, mantém o lugar certo
     * mesmo com a tela filtrada ou desatualizada.
     */
    public function move(KanbanBoard $board, KanbanCard $card, KanbanColumn $column, ?KanbanCard $before, User $user): void
    {
        DB::transaction(function () use ($board, $card, $column, $before, $user) {
            $this->lock($column);
            $from = $card->column()->firstOrFail();

            if (! $from->is($column)) {
                $this->assertRoom($column, $card);
            }

            $order = $column->cards()->whereKeyNot($card->getKey())->pluck('id');
            $index = $before === null ? false : $order->search($before->getKey());
            $order->splice($index === false ? $order->count() : $index, 0, [$card->getKey()]);

            $card->forceFill([
                'kanban_column_id' => $column->getKey(),
                'done_at' => $column->is_done ? ($card->done_at ?? now()) : null,
            ])->save();
            $card->setRelation('column', $column);

            foreach ($order->values() as $i => $id) {
                KanbanCard::query()->whereKey($id)->where('position', '!=', $i + 1)->toBase()->update(['position' => $i + 1]);
            }

            if (! $from->is($column)) {
                $this->history->record($board, $user, 'card_moved', ['card' => $card->title, 'from' => $from->name, 'to' => $column->name]);
            }
        });
    }

    /**
     * Arquivar tira o cartão do quadro, sem apagar nada. O lugar na coluna fica guardado.
     */
    public function archive(KanbanBoard $board, KanbanCard $card, User $user): void
    {
        DB::transaction(function () use ($board, $card, $user) {
            $card->forceFill(['archived_at' => now()])->save();
            $this->history->record($board, $user, 'card_archived', ['card' => $card->title]);
        });
    }

    public function restore(KanbanBoard $board, KanbanCard $card, User $user): void
    {
        DB::transaction(function () use ($board, $card, $user) {
            $column = $card->column()->firstOrFail();
            $this->lock($column);
            $this->assertRoom($column, $card);

            $card->forceFill(['archived_at' => null])->save();
            $this->history->record($board, $user, 'card_restored', ['card' => $card->title]);
        });
    }

    /**
     * Cópia na mesma coluna, no fim. Responsáveis entram; subtarefas voltam abertas.
     */
    public function duplicate(KanbanBoard $board, KanbanCard $card, User $user): KanbanCard
    {
        return DB::transaction(function () use ($board, $card, $user) {
            $column = $card->column()->firstOrFail();
            $this->lock($column);
            $this->assertRoom($column, null);

            $copy = new KanbanCard([
                'title' => Str::limit($card->title.' (cópia)', 200, ''),
                'description' => $card->description,
                'priority' => $card->priority,
                'color' => $card->color,
                'due_date' => $card->due_date,
            ]);
            $copy->forceFill([
                'company_id' => $board->company_id,
                'kanban_board_id' => $board->getKey(),
                'kanban_column_id' => $column->getKey(),
                'created_by' => $user->getKey(),
                'position' => (int) $column->cards()->max('position') + 1,
                'done_at' => $column->is_done ? now() : null,
            ])->save();

            $copy->assignees()->sync($card->assignees->pluck('id')->all());
            foreach ($card->subtasks as $subtask) {
                $copy->subtasks()->create(['title' => $subtask->title]);
            }

            $this->history->record($board, $user, 'card_duplicated', ['card' => $card->title, 'copy' => $copy->title]);

            return $copy;
        });
    }

    public function delete(KanbanBoard $board, KanbanCard $card, User $user): void
    {
        $this->guard->delete($card, fn () => $this->history->record($board, $user, 'card_deleted', ['card' => $card->title]));
    }

    /**
     * Limite de cartões da coluna (WIP). Cartão arquivado não conta; o que está sendo movido também não.
     */
    private function assertRoom(KanbanColumn $column, ?KanbanCard $moving): void
    {
        if ($column->card_limit === null) {
            return;
        }

        $count = $column->cards()
            ->whereNull('archived_at')
            ->when($moving, fn ($q) => $q->whereKeyNot($moving->getKey()))
            ->count();

        if ($count >= $column->card_limit) {
            throw ValidationException::withMessages(['column' => __('kanban.flash.wip_full', ['column' => $column->name, 'limit' => $column->card_limit])]);
        }
    }

    /**
     * Duas pessoas mexendo na mesma coluna: a segunda espera a primeira.
     */
    private function lock(KanbanColumn $column): void
    {
        KanbanColumn::query()->whereKey($column->getKey())->lockForUpdate()->first();
    }
}
