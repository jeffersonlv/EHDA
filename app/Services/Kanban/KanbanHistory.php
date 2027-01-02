<?php

namespace App\Services\Kanban;

use App\Models\KanbanActivity;
use App\Models\KanbanBoard;
use App\Models\User;

/**
 * Escreve o histórico do quadro. Os textos ficam em lang/pt_BR/kanban.php (activity.events).
 */
class KanbanHistory
{
    /**
     * @param  array<string, string>  $meta
     */
    public function record(KanbanBoard $board, ?User $user, string $event, array $meta = []): void
    {
        $activity = new KanbanActivity(['event' => $event, 'meta' => $meta]);
        $activity->forceFill([
            'company_id' => $board->company_id,
            'kanban_board_id' => $board->getKey(),
            'user_id' => $user?->getKey(),
        ])->save();
    }
}
