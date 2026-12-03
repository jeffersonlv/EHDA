<?php

namespace App\Http\Controllers;

use App\Http\Requests\PostSale\InvoiceRequest;
use App\Models\CommitmentNote;
use App\Models\Invoice;
use App\Models\Tender;
use App\Services\PostSale\InvoiceService;
use App\Support\Money;
use App\Support\PostSale\PostSaleVisibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Nota fiscal do empenho (A03a). {commitmentNote} é do edital da URL (scopeBindings); a NF não tem UUID na URL:
 * é alcançada pelo empenho (1:1). O tributo real só aparece e só é gravado para quem vê "Margens" (InvoiceRequest).
 */
class InvoiceController extends Controller
{
    public function create(Request $request, Tender $tender, CommitmentNote $commitmentNote): View|RedirectResponse
    {
        $this->authorize('viewPostSale', $tender);
        $this->authorize('create', Invoice::class);

        if ($commitmentNote->invoice()->exists()) {
            return redirect()->route('tenders.invoices.edit', [$tender, $commitmentNote]);
        }

        return $this->form($request, $tender, $commitmentNote, new Invoice);
    }

    public function store(InvoiceRequest $request, Tender $tender, CommitmentNote $commitmentNote, InvoiceService $service): RedirectResponse
    {
        $this->authorize('viewPostSale', $tender);
        $this->authorize('create', Invoice::class);

        return $this->done($tender, $commitmentNote, $service->save($commitmentNote, $request->invoiceData(), $request->user()), __('post_sale.invoice.saved'));
    }

    public function edit(Request $request, Tender $tender, CommitmentNote $commitmentNote): View
    {
        $this->authorize('viewPostSale', $tender);
        $invoice = $this->invoiceOf($commitmentNote);
        $this->authorize('update', $invoice);

        return $this->form($request, $tender, $commitmentNote, $invoice);
    }

    public function update(InvoiceRequest $request, Tender $tender, CommitmentNote $commitmentNote, InvoiceService $service): RedirectResponse
    {
        $this->authorize('viewPostSale', $tender);
        $this->authorize('update', $this->invoiceOf($commitmentNote));

        return $this->done($tender, $commitmentNote, $service->save($commitmentNote, $request->invoiceData(), $request->user()), __('post_sale.invoice.saved'));
    }

    public function destroy(Tender $tender, CommitmentNote $commitmentNote, InvoiceService $service): RedirectResponse
    {
        $this->authorize('viewPostSale', $tender);
        $invoice = $this->invoiceOf($commitmentNote);
        $this->authorize('delete', $invoice);

        $service->delete($invoice);

        return redirect()->route('tenders.post-sale.show', $tender)->with('status', __('post_sale.invoice.deleted'));
    }

    private function invoiceOf(CommitmentNote $note): Invoice
    {
        return $note->invoice ?? abort(404);
    }

    /**
     * O valor da NF diferente do empenho é só um aviso (plano 2.4).
     */
    private function done(Tender $tender, CommitmentNote $note, Invoice $invoice, string $status): RedirectResponse
    {
        $redirect = redirect()->route('tenders.post-sale.show', $tender)->with('status', $status);

        return Money::toCents((string) $invoice->amount) === Money::toCents((string) $note->amount)
            ? $redirect
            : $redirect->with('warning', __('post_sale.invoice.differs', ['invoice' => Money::format(Money::toCents((string) $invoice->amount)), 'note' => Money::format(Money::toCents((string) $note->amount))]));
    }

    private function form(Request $request, Tender $tender, CommitmentNote $note, Invoice $invoice): View
    {
        $see = PostSaleVisibility::for($request->user());
        $tender->load('publicBody');
        $note->load(['items.tenderItem.product', 'items.invoiceItem']);

        return view('post-sale.invoice-form', [
            'tender' => $tender,
            'company' => $request->user()->company,
            'informed' => $tender->items()->get()->filter->isLocked()->count(),
            'canSeeProducts' => $see->products,
            'see' => $see,
            'note' => $note,
            'invoice' => $invoice,
            'lines' => $note->items,
        ]);
    }
}
