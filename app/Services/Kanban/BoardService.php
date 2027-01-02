<?php

namespace App\Services\Kanban;

use App\Enums\KanbanTone;
use App\Models\KanbanBoard;
use App\Models\KanbanColumn;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Quadros do Kanban (ADR-0030): criação com as colunas padrão, dados e quem participa.
 */
class BoardService
{
    public function __construct(private readonly KanbanHistory $history) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $memberIds
     */
    public function create(array $data, array $memberIds, User $user): KanbanBoard
    {
        return DB::transaction(function () use ($data, $memberIds, $user) {
            $board = new KanbanBoard($data);
            $board->forceFill(['company_id' => $user->company_id, 'created_by' => $user->getKey()])->save();
            $this->syncMembers($board, $memberIds);

            foreach ([['todo', KanbanTone::Neutral], ['doing', KanbanTone::Brand], ['done', KanbanTone::Success]] as $i => [$key, $tone]) {
                $column = new KanbanColumn(['name' => __("kanban.default_columns.{$key}"), 'tone' => $tone, 'is_done' => $key === 'done']);
                $column->forceFill(['company_id' => $board->company_id, 'kanban_board_id' => $board->getKey(), 'position' => $i + 1])->save();
            }

            $this->history->record($board, $user, 'board_created');

            return $board;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $memberIds
     */
    public function update(KanbanBoard $board, array $data, array $memberIds, User $user): void
    {
        DB::transaction(function () use ($board, $data, $memberIds, $user) {
            $board->update($data);
            $this->syncMembers($board, $memberIds);
            $this->history->record($board, $user, 'board_updated');
        });
    }

    /**
     * Quem pode ser responsável por um cartão: usuários ativos da empresa que enxergam o quadro.
     *
     * @return Collection<int, User>
     */
    public function participants(KanbanBoard $board): Collection
    {
        $users = self::companyUsers($board->company_id);

        if (! $board->is_private) {
            return $users;
        }

        $memberIds = $board->members()->pluck('users.id')->all();

        return $users->filter(fn (User $u) => in_array($u->getKey(), $memberIds, true) || $board->isManagedBy($u))->values();
    }

    /**
     * @return Collection<int, User>
     */
    public static function companyUsers(int $companyId): Collection
    {
        return User::query()->with('role')->where('company_id', $companyId)->where('active', true)->orderBy('name')->get();
    }

    /**
     * Quadro aberto à empresa não guarda membros.
     *
     * @param  list<int>  $memberIds
     */
    private function syncMembers(KanbanBoard $board, array $memberIds): void
    {
        $board->members()->sync($board->is_private ? array_diff($memberIds, [$board->created_by]) : []);
    }
}
