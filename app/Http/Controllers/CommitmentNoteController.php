<?php

namespace App\Http\Controllers;

use App\Enums\Module;
use App\Http\Requests\PostSale\CommitmentNoteRequest;
use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Tender;
use App\Services\Permissions\PermissionResolver;
use App\Services\PostSale\CommitmentNoteService;
use App\Support\DecimalQuantity;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Notas de empenho do edital (M5a). {commitmentNote} é do edital da URL (scopeBindings). Finos: autorizam,
 * validam e chamam o CommitmentNoteService (R2, R3 e R13 no servidor).
 */
class CommitmentNoteController extends Controller
{
    public function create(Request $request, Tender $tender): View
    {
        $this->authorize('viewPostSale', $tender);
        $this->authorize('create', CommitmentNote::class);

        return $this->form($request, $tender, new CommitmentNote);
    }

    public function store(CommitmentNoteRequest $request, Tender $tender, CommitmentNoteService $service): RedirectResponse
    {
        $this->authorize('viewPostSale', $tender);
        $this->authorize('create', CommitmentNote::class);

        [, $warnings] = $service->save($tender, null, $request->noteData(), $request->user());

        return $this->done($tender, __('post_sale.note.created'), $warnings);
    }

    public function edit(Request $request, Tender $tender, CommitmentNote $commitmentNote): View|RedirectResponse
    {
        $this->authorize('viewPostSale', $tender);
        $this->authorize('update', $commitmentNote);

        // A03a: depois da nota fiscal o empenho fica travado.
        if ($commitmentNote->invoice()->exists()) {
            return redirect()->route('tenders.post-sale.show', $tender)->with('warning', __('post_sale.validation.note_locked'));
        }

        return $this->form($request, $tender, $commitmentNote);
    }

    public function update(CommitmentNoteRequest $request, Tender $tender, CommitmentNote $commitmentNote, CommitmentNoteService $service): RedirectResponse
    {
        $this->authorize('viewPostSale', $tender);
        $this->authorize('update', $commitmentNote);

        [, $warnings] = $service->save($tender, $commitmentNote, $request->noteData(), $request->user());

        return $this->done($tender, __('post_sale.note.updated'), $warnings);
    }

    public function destroy(Tender $tender, CommitmentNote $commitmentNote, CommitmentNoteService $service): RedirectResponse
    {
        $this->authorize('viewPostSale', $tender);
        $this->authorize('delete', $commitmentNote);

        $service->delete($commitmentNote);

        return $this->done($tender, __('post_sale.note.deleted'), []);
    }

    /**
     * @param  list<string>  $warnings
     */
    private function done(Tender $tender, string $status, array $warnings): RedirectResponse
    {
        $redirect = redirect()->route('tenders.post-sale.show', $tender)->with('status', $status);

        return $warnings === [] ? $redirect : $redirect->with('warning', implode(' ', $warnings));
    }

    private function form(Request $request, Tender $tender, CommitmentNote $note): View
    {
        $tender->load(['publicBody', 'items.product']);
        $won = $tender->items->filter->isWon()->values();

        // Quanto já está empenhado em OUTRAS notas (na edição, a própria nota sai da soma, R13).
        $byItem = CommitmentNoteItem::quantitiesByItem($won->modelKeys(), $note->exists ? $note->getKey() : null);
        $others = [];
        foreach ($won as $item) {
            $others[$item->uuid] = array_sum(array_map(fn (string $q) => DecimalQuantity::toThousandths($q), $byItem[$item->getKey()] ?? []));
        }

        $lines = $note->exists
            ? $note->items()->with('tenderItem:id,uuid')->get()->map(fn ($l) => [
                'tender_item' => $l->tenderItem->uuid, 'quantity' => Money::inputTrim((string) $l->quantity), 'unit_price' => Money::input((string) $l->unit_price),
            ])->all()
            : [];

        return view('post-sale.note-form', [
            'tender' => $tender,
            'company' => $request->user()->company,
            'informed' => $tender->items->filter->isLocked()->count(),
            'canSeeProducts' => app(PermissionResolver::class)->allows($request->user(), Module::Products),
            'note' => $note,
            'won' => $won,
            'others' => $others,
            'lines' => $lines,
        ]);
    }
}
