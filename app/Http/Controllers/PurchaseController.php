<?php

namespace App\Http\Controllers;

use App\Enums\QuoteStatus;
use App\Http\Requests\PostSale\PurchaseRequest;
use App\Models\CommitmentNoteItem;
use App\Models\Purchase;
use App\Models\Quote;
use App\Models\Supplier;
use App\Models\Tender;
use App\Services\PostSale\PurchaseService;
use App\Support\Money;
use App\Support\PostSale\PostSaleVisibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Compra por item de empenho (M5b). {commitmentNoteItem} é do edital da URL (scopeBindings). A compra não tem UUID
 * na URL: é alcançada pelo item de empenho. Exige "Margens" (PurchasePolicy).
 */
class PurchaseController extends Controller
{
    public function create(Request $request, Tender $tender, CommitmentNoteItem $commitmentNoteItem, PurchaseService $service): View|RedirectResponse
    {
        $this->authorize('viewPostSale', $tender);
        $this->authorize('create', Purchase::class);

        if ($commitmentNoteItem->purchase()->exists()) {
            return redirect()->route('tenders.purchases.edit', [$tender, $commitmentNoteItem]);
        }

        return $this->form($request, $tender, $commitmentNoteItem, new Purchase, $service, is_string($request->query('quote')) ? $request->query('quote') : null);
    }

    public function store(PurchaseRequest $request, Tender $tender, CommitmentNoteItem $commitmentNoteItem, PurchaseService $service): RedirectResponse
    {
        $this->authorize('viewPostSale', $tender);
        $this->authorize('create', Purchase::class);

        $service->save($commitmentNoteItem, $request->purchaseData(), $request->user());

        return $this->done($tender, __('post_sale.purchase.saved'));
    }

    public function edit(Request $request, Tender $tender, CommitmentNoteItem $commitmentNoteItem, PurchaseService $service): View
    {
        $this->authorize('viewPostSale', $tender);
        $purchase = $this->purchaseOf($commitmentNoteItem);
        $this->authorize('update', $purchase);

        return $this->form($request, $tender, $commitmentNoteItem, $purchase, $service, is_string($request->query('quote')) ? $request->query('quote') : null);
    }

    public function update(PurchaseRequest $request, Tender $tender, CommitmentNoteItem $commitmentNoteItem, PurchaseService $service): RedirectResponse
    {
        $this->authorize('viewPostSale', $tender);
        $this->authorize('update', $this->purchaseOf($commitmentNoteItem));

        $service->save($commitmentNoteItem, $request->purchaseData(), $request->user());

        return $this->done($tender, __('post_sale.purchase.saved'));
    }

    public function destroy(Tender $tender, CommitmentNoteItem $commitmentNoteItem, PurchaseService $service): RedirectResponse
    {
        $this->authorize('viewPostSale', $tender);
        $purchase = $this->purchaseOf($commitmentNoteItem);
        $this->authorize('delete', $purchase);

        $service->delete($purchase);

        return $this->done($tender, __('post_sale.purchase.deleted'));
    }

    public function received(Tender $tender, CommitmentNoteItem $commitmentNoteItem, PurchaseService $service): RedirectResponse
    {
        $this->authorize('viewPostSale', $tender);
        $purchase = $this->purchaseOf($commitmentNoteItem);
        $this->authorize('markReceived', $purchase);

        $service->markReceived($purchase, request()->user());

        return $this->done($tender, __('post_sale.purchase.received_saved'));
    }

    public function unreceived(Tender $tender, CommitmentNoteItem $commitmentNoteItem, PurchaseService $service): RedirectResponse
    {
        $this->authorize('viewPostSale', $tender);
        $purchase = $this->purchaseOf($commitmentNoteItem);
        $this->authorize('markReceived', $purchase);

        $service->unmarkReceived($purchase);

        return $this->done($tender, __('post_sale.purchase.unreceived_saved'));
    }

    private function purchaseOf(CommitmentNoteItem $line): Purchase
    {
        return $line->purchase ?? abort(404);
    }

    private function done(Tender $tender, string $status): RedirectResponse
    {
        return redirect()->route('tenders.post-sale.show', $tender)->with('status', $status);
    }

    private function form(Request $request, Tender $tender, CommitmentNoteItem $line, Purchase $purchase, PurchaseService $service, ?string $quoteUuid): View
    {
        $see = PostSaleVisibility::for($request->user());
        $line->load(['note', 'tenderItem.product']);
        $tender->load('publicBody');
        $draft = $service->draft($line, $quoteUuid ?? ($purchase->exists ? $purchase->quote?->uuid : null), $see);
        // O orçamento escolhido na tela só preenche campos novos; compra existente mostra o que está gravado.
        $values = $purchase->exists && $quoteUuid === null ? [
            'unit_cost' => Money::input((string) $purchase->unit_cost),
            'freight' => Money::input((string) $purchase->freight),
            'delivery_days' => $purchase->delivery_days === null ? '' : (string) $purchase->delivery_days,
            'estimated_tax_pct' => Money::inputTrim($purchase->estimated_tax_pct === null ? null : (string) $purchase->estimated_tax_pct),
        ] : $draft['values'];
        $quote = $draft['quote'] ?? ($purchase->exists && $quoteUuid === null ? $purchase->quote()->with($see->suppliers ? ['supplier:id,uuid,name'] : [])->first() : null);
        $productId = $line->tenderItem->product_id;

        return view('post-sale.purchase-form', [
            'tender' => $tender,
            'company' => $request->user()->company,
            'informed' => $tender->items()->get()->filter->isLocked()->count(),
            'canSeeProducts' => $see->products,
            'see' => $see,
            'line' => $line,
            'purchase' => $purchase,
            'values' => $values,
            'notices' => $draft['notices'],
            'quote' => $quote,
            'suppliers' => $see->suppliers ? Supplier::query()->orderBy('name')->pluck('name', 'uuid')->all() : [],
            'quotes' => $see->quotes
                ? Quote::query()->with($see->suppliers ? ['supplier:id,name'] : [])->where('product_id', $productId)->where('status', QuoteStatus::Answered->value)->orderByDesc('answered_at')->get()
                : collect(),
            'selectedSupplier' => $quote?->supplier?->uuid ?? ($purchase->exists ? $purchase->supplier?->uuid : null),
        ]);
    }
}
