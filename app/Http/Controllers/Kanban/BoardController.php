<?php

namespace App\Http\Controllers\Kanban;

use App\Http\Controllers\Controller;
use App\Http\Requests\Kanban\BoardRequest;
use App\Models\KanbanBoard;
use App\Models\User;
use App\Services\DeletionGuard;
use App\Services\Kanban\BoardService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Quadros do Kanban (ADR-0030): lista, quadro, criação, dados e exclusão.
 */
class BoardController extends Controller
{
    public function __construct(private readonly BoardService $boards) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $today = $user->company->today()->toDateString();

        return view('kanban.index', [
            'boards' => KanbanBoard::query()->visibleTo($user)->with('creator:id,name')
                ->withCount([
                    'cards as open_count' => fn (Builder $q) => $q->whereNull('done_at'),
                    'cards as overdue_count' => fn (Builder $q) => $q->whereNull('done_at')->where('due_date', '<', $today),
                ])
                ->orderBy('name')->orderBy('id')->get(),
        ]);
    }

    public function show(Request $request, KanbanBoard $board): View
    {
        $user = $request->user();
        $mine = $request->boolean('mine');

        $board->load(['columns.cards' => fn ($q) => $q
            ->whereNull('archived_at')
            ->when($mine, fn ($q) => $q->whereHas('assignees', fn (Builder $a) => $a->whereKey($user->getKey())))
            ->with(['assignees:id,name', 'tender:id,company_id,uuid,number', 'subtasks' => fn ($s) => $s->orderBy('id')])
            ->withCount(['subtasks', 'subtasks as subtasks_done_count' => fn (Builder $s) => $s->whereNotNull('done_at')])]);

        return view('kanban.show', ['board' => $board, 'mine' => $mine, 'today' => $user->company->today()]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new KanbanBoard);
    }

    public function store(BoardRequest $request): RedirectResponse
    {
        $board = $this->boards->create($request->boardData(), $this->memberIds($request), $request->user());

        return redirect()->route('kanban.show', $board)->with('status', __('kanban.flash.board_created'));
    }

    public function edit(Request $request, KanbanBoard $board): View
    {
        return $this->form($request, $board->load('members')->loadCount('cards'));
    }

    public function update(BoardRequest $request, KanbanBoard $board): RedirectResponse
    {
        $this->boards->update($board, $request->boardData(), $this->memberIds($request), $request->user());

        return redirect()->route('kanban.show', $board)->with('status', __('kanban.flash.board_updated'));
    }

    public function destroy(KanbanBoard $board, DeletionGuard $guard): RedirectResponse
    {
        $guard->delete($board);

        return redirect()->route('kanban.index')->with('status', __('kanban.flash.board_deleted'));
    }

    private function form(Request $request, KanbanBoard $board): View
    {
        $ownerId = $board->exists ? $board->created_by : $request->user()->getKey();

        return view('kanban.form', [
            'board' => $board,
            'people' => BoardService::companyUsers($request->user()->company_id)->reject(fn (User $u) => $u->getKey() === $ownerId || $u->isCompanyAdmin()),
        ]);
    }

    /**
     * @return list<int>
     */
    private function memberIds(BoardRequest $request): array
    {
        return User::query()->where('company_id', $request->user()->company_id)->whereIn('uuid', $request->validated('members', []))->pluck('id')->all();
    }
}
