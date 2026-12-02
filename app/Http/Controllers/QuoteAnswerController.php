<?php

namespace App\Http\Controllers;

use App\Enums\QuoteStatus;
use App\Http\Requests\Quotes\AnswerQuoteRequest;
use App\Models\Quote;
use App\Services\AuditLogger;
use App\Services\Documents\DocumentStorage;
use App\Services\Quotes\QuoteAnswerService;
use App\Support\Money;
use App\Support\Quotes\QuoteVisibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Detalhe e devolutiva do orçamento (M3): ver a solicitação, registrar/corrigir a resposta com
 * PDF opcional e baixar o PDF. Arquivo só pelo DocumentStorage (pasta quotes/, cota única).
 */
class QuoteAnswerController extends Controller
{
    public function show(Quote $quote): View
    {
        $this->authorize('view', $quote);

        $user = request()->user();
        $see = QuoteVisibility::for($user);
        $quote->load([
            'product', 'supplier:id,uuid,name', 'requester:id,name', 'answerer:id,name',
            ...($see->suppliers ? ['contact'] : []),
            ...($see->tenders ? ['tenderItem.tender'] : []),
        ]);

        return view('quotes.show', [
            'quote' => $quote,
            'company' => $user->company,
            'see' => $see,
            'canUpdate' => $user->can('update', $quote),
            'preview' => $this->preview($quote),
            'compareParams' => array_filter([
                'product' => $quote->product->uuid,
                'tender_item' => $see->tenders ? $quote->tenderItem?->uuid : null,
            ]),
        ]);
    }

    public function update(AnswerQuoteRequest $request, Quote $quote, QuoteAnswerService $service): RedirectResponse
    {
        $this->authorize('update', $quote);

        $first = ! $quote->isAnswered();

        $service->answer($quote, $request->answerData(), $request->file('file'), $request->boolean('remove_attachment'), $request->user());

        return redirect()->route('quotes.show', $quote)->with('status', __($first ? 'quotes.flash.answered' : 'quotes.flash.updated', ['code' => $quote->code()]));
    }

    public function attachment(Quote $quote, DocumentStorage $storage, AuditLogger $audit): StreamedResponse
    {
        $this->authorize('view', $quote);

        if (! $quote->hasAttachment()) {
            throw new NotFoundHttpException;
        }

        $response = $storage->downloadPdf((string) $quote->datasheet_path, (string) $quote->datasheet_original_name, $quote->company()->firstOrFail(), DocumentStorage::QUOTES);

        $audit->log('quotes.attachment_downloaded', $quote);

        return $response;
    }

    /**
     * Prévia da devolutiva, calculada no servidor com os valores salvos (D11): preço × alvo,
     * melhor preço dos outros respondidos do produto e custo total para a quantidade do pedido.
     *
     * @return array{vs_target: ?array{cents: int, pct: float}, best: ?array{price: int, supplier: string}, total: ?int}|null
     */
    private function preview(Quote $quote): ?array
    {
        if (! $quote->isAnswered()) {
            return null;
        }

        $price = Money::toCents((string) $quote->price);
        $vsTarget = null;

        if ($quote->target_price !== null && Money::toCents((string) $quote->target_price) > 0) {
            $target = Money::toCents((string) $quote->target_price);
            $vsTarget = ['cents' => $price - $target, 'pct' => round(($price - $target) / $target * 100, 1)];
        }

        $best = Quote::query()->with('supplier:id,name')->where('product_id', $quote->product_id)
            ->where('status', QuoteStatus::Answered->value)->whereKeyNot($quote->getKey())->get()
            ->sortBy(fn (Quote $q) => Money::toCents((string) $q->price))->first();

        return [
            'vs_target' => $vsTarget,
            'best' => $best === null ? null : ['price' => Money::toCents((string) $best->price), 'supplier' => $best->supplier->name],
            'total' => $quote->totalCostCents((string) $quote->reference_quantity),
        ];
    }
}
