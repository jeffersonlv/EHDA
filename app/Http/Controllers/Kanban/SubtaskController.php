<?php

namespace App\Http\Controllers\Kanban;

use App\Http\Controllers\Controller;
use App\Models\KanbanBoard;
use App\Models\KanbanCard;
use App\Models\KanbanSubtask;
use App\Services\DeletionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Subtarefas de um cartão do Kanban (ADR-0030).
 */
class SubtaskController extends Controller
{
    public function store(Request $request, KanbanBoard $board, KanbanCard $card): RedirectResponse
    {
        $data = $request->validate(['subtask_title' => ['required', 'string', 'max:200']]);

        $subtask = new KanbanSubtask(['title' => $data['subtask_title']]);
        $subtask->forceFill(['company_id' => $card->company_id, 'kanban_card_id' => $card->getKey()])->save();

        return $this->back($board, $card);
    }

    public function toggle(Request $request, KanbanBoard $board, KanbanCard $card, KanbanSubtask $subtask): RedirectResponse
    {
        $subtask->forceFill(['done_at' => $subtask->done_at === null ? now() : null])->save();

        // Marcar no cartão do quadro volta ao quadro; na tela do cartão, volta a ele.
        if ($request->input('from') === 'board') {
            return redirect()->route('kanban.show', $board);
        }

        return $this->back($board, $card);
    }

    public function destroy(KanbanBoard $board, KanbanCard $card, KanbanSubtask $subtask, DeletionGuard $guard): RedirectResponse
    {
        $guard->delete($subtask);

        return $this->back($board, $card);
    }

    private function back(KanbanBoard $board, KanbanCard $card): RedirectResponse
    {
        return redirect()->route('kanban.cards.show', [$board, $card]);
    }
}
