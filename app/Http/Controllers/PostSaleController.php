<?php

namespace App\Http\Controllers;

use App\Models\CommitmentNote;
use App\Models\Purchase;
use App\Models\Tender;
use App\Services\AuditLogger;
use App\Services\PostSale\PostSaleReport;
use App\Support\CsvExporter;
use App\Support\DecimalQuantity;
use App\Support\PostSale\PostSaleCsv;
use App\Support\PostSale\PostSaleProgress;
use App\Support\PostSale\PostSaleVisibility;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Aba Pós-venda: tela bloqueada sem item vencido (200) ou o fluxo Empenho → Compra → Nota fiscal → Margem
 * (M5b/A03a) e a exportação CSV do edital. Sem "Ver" em Margens, valores de compra, tributo e margens nem chegam à view.
 */
class PostSaleController extends Controller
{
    public function show(Request $request, Tender $tender): View
    {
        $this->authorize('viewPostSale', $tender);

        $see = PostSaleVisibility::for($request->user());
        $report = PostSaleReport::for($tender, $see);

        $won = $tender->items->filter->isWon();
        $committed = [];

        foreach ($tender->commitmentNotes as $note) {
            foreach ($note->items as $line) {
                $committed[$line->tender_item_id] = ($committed[$line->tender_item_id] ?? 0) + DecimalQuantity::toThousandths((string) $line->quantity);
            }
        }

        $lines = $tender->commitmentNotes->flatMap->items;
        $fullyCommitted = $won->filter(fn ($i) => ($committed[$i->getKey()] ?? 0) >= $i->wonQuantityMilli())->count();
        $withPurchase = $lines->filter(fn ($l) => $l->purchase !== null);
        $invoiceItems = $lines->filter(fn ($l) => $l->invoiceItem !== null);
        $steps = PostSaleProgress::steps(
            $won->count(), $fullyCommitted, $tender->commitmentNotes->count(), $lines->count(), $withPurchase->count(),
            $withPurchase->filter(fn ($l) => $l->purchase->estimated_tax_pct !== null)->count(),
            $tender->commitmentNotes->filter(fn ($n) => $n->invoice !== null)->count(),
            $invoiceItems->count(), $invoiceItems->filter(fn ($l) => $l->invoiceItem->tax_pct !== null)->count(),
        );

        return view('post-sale.show', [
            'see' => $see,
            'steps' => $steps,
            'margins' => $report->margins,
            'consolidated' => $report->consolidated,
            'canPurchase' => $request->user()->can('create', Purchase::class),
            'tender' => $tender,
            'company' => $request->user()->company,
            'informed' => $tender->items->filter->isLocked()->count(),
            'canSeeProducts' => $see->products,
            'won' => $won,
            'lost' => $tender->items->reject->isWon(),
            'committed' => $committed,
            'hasRemaining' => $won->contains(fn ($i) => ($committed[$i->getKey()] ?? 0) < $i->wonQuantityMilli()),
        ]);
    }

    /**
     * CSV do pós-venda do edital (M5 3.7, P14): uma linha por item de empenho (e por item vencido ainda sem empenho).
     * Colunas de valor de compra, tributo e margem só com "Margens" (ver e exportar); fornecedor, orçamento e produto
     * só com o "Ver" do módulo de origem.
     */
    public function export(Request $request, Tender $tender, AuditLogger $audit): StreamedResponse
    {
        $this->authorize('viewPostSale', $tender);
        $this->authorize('export', CommitmentNote::class);

        $company = $request->user()->company;
        $see = PostSaleVisibility::for($request->user());
        $columns = PostSaleCsv::columns($see);
        $rows = PostSaleCsv::rows(PostSaleReport::for($tender, $see), $tender, $columns, $see);

        $audit->log('post_sale.exported', $tender, ['filters' => ['tender' => $tender->uuid], 'rows' => count($rows), 'with_financials' => PostSaleCsv::withFinancials($see)]);

        return CsvExporter::fromIterable(
            __('post_sale.export.filename').'-'.str($tender->number)->slug().'-'.now($company->timezone())->format('Y-m-d').'.csv',
            PostSaleCsv::header($columns),
            $rows,
        );
    }
}
