<?php

namespace App\Http\Controllers\Kanban;

use App\Http\Controllers\Controller;
use App\Http\Requests\Kanban\ColumnRequest;
use App\Models\KanbanBoard;
use App\Models\KanbanColumn;
use App\Services\Kanban\ColumnService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Colunas de um quadro do Kanban (ADR-0030).
 */
class ColumnController extends Controller
{
    public function __construct(private readonly ColumnService $columns) {}

    public function index(KanbanBoard $board): View
    {
        return view('kanban.columns', ['board' => $board, 'columns' => $board->columns()->withCount('cards')->get()]);
    }

    public function create(KanbanBoard $board): View
    {
        return view('kanban.column-form', ['board' => $board, 'column' => new KanbanColumn(['tone' => 'neutral'])]);
    }

    public function store(ColumnRequest $request, KanbanBoard $board): RedirectResponse
    {
        $this->columns->create($board, $request->validated(), $request->user());

        return $this->back($board, 'column_created');
    }

    public function edit(KanbanBoard $board, KanbanColumn $column): View
    {
        return view('kanban.column-form', ['board' => $board, 'column' => $column]);
    }

    public function update(ColumnRequest $request, KanbanBoard $board, KanbanColumn $column): RedirectResponse
    {
        $this->columns->update($board, $column, $request->validated(), $request->user());

        return $this->back($board, 'column_updated');
    }

    public function shift(Request $request, KanbanBoard $board, KanbanColumn $column): RedirectResponse
    {
        $data = $request->validate(['direction' => ['required', 'in:left,right']]);
        $this->columns->shift($board, $column, $data['direction'] === 'left' ? -1 : 1);

        return $this->back($board, 'column_moved');
    }

    public function destroy(Request $request, KanbanBoard $board, KanbanColumn $column): RedirectResponse
    {
        $this->columns->delete($board, $column, $request->user());

        return $this->back($board, 'column_deleted');
    }

    private function back(KanbanBoard $board, string $message): RedirectResponse
    {
        return redirect()->route('kanban.columns.index', $board)->with('status', __("kanban.flash.{$message}"));
    }
}
