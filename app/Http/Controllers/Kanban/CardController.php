<?php

namespace App\Http\Controllers\Kanban;

use App\Http\Controllers\Controller;
use App\Http\Requests\Kanban\CardRequest;
use App\Models\KanbanBoard;
use App\Models\KanbanCard;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Supplier;
use App\Models\Tender;
use App\Models\User;
use App\Services\Kanban\BoardService;
use App\Services\Kanban\CardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Cartões do Kanban (ADR-0030): criação rápida no quadro, detalhe, edição, mudança de lugar e exclusão.
 */
class CardController extends Controller
{
    public function __construct(private readonly CardService $cards) {}

    public function store(Request $request, KanbanBoard $board): RedirectResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:200'], 'column' => ['required', 'uuid']]);
        $column = $board->columns()->where('uuid', $data['column'])->firstOrFail();

        $this->cards->create($board, $column, ['title' => $data['title']], $request->user());

        return redirect()->route('kanban.show', $board)->with('status', __('kanban.flash.card_created'));
    }

    public function show(Request $request, KanbanBoard $board, KanbanCard $card, BoardService $boards): View
    {
        $card->load(['column', 'assignees', 'subtasks', 'creator:id,name', 'tender:id,company_id,uuid,number,object', 'publicBody:id,company_id,uuid,name', 'product:id,company_id,uuid,name', 'supplier:id,company_id,uuid,name']);

        return view('kanban.card', [
            'board' => $board,
            'card' => $card,
            'columns' => $board->columns()->get(),
            'people' => $boards->participants($board)->merge($card->assignees)->unique('id')->sortBy('name'),
            'today' => $request->user()->company->today(),
            'tenderOptions' => Tender::query()->orderByDesc('session_at')->limit(300)->get(['uuid', 'number', 'object'])
                ->mapWithKeys(fn (Tender $t) => [$t->uuid => $t->number.' · '.Str::limit($t->object, 60)])->all(),
            'bodyOptions' => PublicBody::query()->orderBy('name')->limit(300)->get(['uuid', 'name'])->mapWithKeys(fn ($m) => [$m->uuid => $m->name])->all(),
            'productOptions' => Product::query()->orderBy('name')->limit(300)->get(['uuid', 'name'])->mapWithKeys(fn ($m) => [$m->uuid => $m->name])->all(),
            'supplierOptions' => Supplier::query()->orderBy('name')->limit(300)->get(['uuid', 'name'])->mapWithKeys(fn ($m) => [$m->uuid => $m->name])->all(),
        ]);
    }

    public function update(CardRequest $request, KanbanBoard $board, KanbanCard $card): RedirectResponse
    {
        $assignees = User::query()->where('company_id', $board->company_id)->whereIn('uuid', $request->validated('assignees', []))->pluck('id')->all();

        $this->cards->update($board, $card, [...$request->cardData(), ...$request->links()], $assignees, $request->column(), $request->user());

        return redirect()->route('kanban.show', $board)->with('status', __('kanban.flash.card_updated'));
    }

    /**
     * Arrastar e soltar. "before": cartão que fica logo abaixo; vazio = fim da coluna.
     */
    public function move(Request $request, KanbanBoard $board, KanbanCard $card): Response|RedirectResponse
    {
        $data = $request->validate(['column' => ['required', 'uuid'], 'before' => ['nullable', 'uuid']]);
        $column = $board->columns()->where('uuid', $data['column'])->firstOrFail();
        $before = isset($data['before']) ? $column->cards()->where('uuid', $data['before'])->first() : null;

        $this->cards->move($board, $card, $column, $before, $request->user());

        // Botão "mover para" no quadro envia um formulário comum: volta ao quadro.
        if ($request->input('from') === 'board') {
            return redirect()->route('kanban.show', $board);
        }

        return response()->noContent();
    }

    public function duplicate(Request $request, KanbanBoard $board, KanbanCard $card): RedirectResponse
    {
        $copy = $this->cards->duplicate($board, $card, $request->user());

        return redirect()->route('kanban.cards.show', [$board, $copy])->with('status', __('kanban.flash.card_duplicated'));
    }

    public function archive(Request $request, KanbanBoard $board, KanbanCard $card): RedirectResponse
    {
        $this->cards->archive($board, $card, $request->user());

        return redirect()->route('kanban.cards.show', [$board, $card])->with('status', __('kanban.flash.card_archived'));
    }

    public function restore(Request $request, KanbanBoard $board, KanbanCard $card): RedirectResponse
    {
        $this->cards->restore($board, $card, $request->user());

        return redirect()->route('kanban.cards.show', [$board, $card])->with('status', __('kanban.flash.card_unarchived'));
    }

    public function destroy(Request $request, KanbanBoard $board, KanbanCard $card): RedirectResponse
    {
        $this->cards->delete($board, $card, $request->user());

        return redirect()->route('kanban.show', $board)->with('status', __('kanban.flash.card_deleted'));
    }
}
