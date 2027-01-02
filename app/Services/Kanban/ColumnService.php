<?php

namespace App\Services\Kanban;

use App\Models\KanbanBoard;
use App\Models\KanbanColumn;
use App\Models\User;
use App\Services\DeletionGuard;
use Illuminate\Support\Facades\DB;

/**
 * Colunas de um quadro do Kanban (ADR-0030): criar, editar, mudar de lugar e excluir.
 */
class ColumnService
{
    public function __construct(private readonly KanbanHistory $history, private readonly DeletionGuard $guard) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(KanbanBoard $board, array $data, User $user): KanbanColumn
    {
        return DB::transaction(function () use ($board, $data, $user) {
            $column = new KanbanColumn($data);
            $column->forceFill([
                'company_id' => $board->company_id,
                'kanban_board_id' => $board->getKey(),
                'position' => (int) $board->columns()->max('position') + 1,
            ])->save();
            $this->history->record($board, $user, 'column_created', ['column' => $column->name]);

            return $column;
        });
    }

    /**
     * Ligar ou desligar "concluído" vale também para os cartões que já estão na coluna.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(KanbanBoard $board, KanbanColumn $column, array $data, User $user): void
    {
        DB::transaction(function () use ($board, $column, $data, $user) {
            $column->update($data);

            if ($column->wasChanged('is_done')) {
                $column->cards()->update(['done_at' => $column->is_done ? now() : null]);
            }

            if ($column->wasChanged()) {
                $this->history->record($board, $user, 'column_updated', ['column' => $column->name]);
            }
        });
    }

    /**
     * Troca de lugar com a vizinha. Na ponta, não faz nada.
     */
    public function shift(KanbanBoard $board, KanbanColumn $column, int $direction): void
    {
        DB::transaction(function () use ($board, $column, $direction) {
            KanbanBoard::query()->whereKey($board->getKey())->lockForUpdate()->first();

            $order = $board->columns()->get();
            $from = $order->search(fn (KanbanColumn $c) => $c->is($column));
            $to = $from + $direction;

            if ($from === false || ! $order->has($to)) {
                return;
            }

            $moved = $order->pull($from);
            $order = $order->values();
            $order->splice($to, 0, [$moved]);
            $order->values()->each(fn (KanbanColumn $c, int $i) => $c->forceFill(['position' => $i + 1])->save());
        });
    }

    public function delete(KanbanBoard $board, KanbanColumn $column, User $user): void
    {
        $this->guard->delete($column, fn () => $this->history->record($board, $user, 'column_deleted', ['column' => $column->name]));
    }
}
