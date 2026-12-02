<?php

namespace App\Http\Controllers;

use App\Models\Purchase;
use App\Models\Tender;
use App\Support\DecimalQuantity;
use App\Support\PostSale\MarginCalculator;
use App\Support\PostSale\PostSaleProgress;
use App\Support\PostSale\PostSaleVisibility;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Aba Pós-venda: tela bloqueada sem item vencido (200) ou o fluxo Empenho → Compra → Margem (M5b; a nota fiscal
 * aparece só como passo "em breve"). Sem "Ver" em Margens, valores de compra, tributo e margens nem chegam à view.
 */
class PostSaleController extends Controller
{
    public function show(Request $request, Tender $tender): View
    {
        $this->authorize('viewPostSale', $tender);

        $see = PostSaleVisibility::for($request->user());
        $tender->load(['publicBody', 'items.product', 'commitmentNotes.items.purchase']);

        // Nomes de fornecedor/orçamento só entram na consulta de quem vê o módulo de origem (3.6).
        $relations = array_keys(array_filter(['supplier:id,name' => $see->suppliers, 'quote:id,number' => $see->quotes]));
        EloquentCollection::make($tender->commitmentNotes->flatMap->items->pluck('purchase')->filter()->values()->all())->load($relations);

        $won = $tender->items->filter->isWon();
        $committed = [];

        foreach ($tender->commitmentNotes as $note) {
            foreach ($note->items as $line) {
                $committed[$line->tender_item_id] = ($committed[$line->tender_item_id] ?? 0) + DecimalQuantity::toThousandths((string) $line->quantity);
            }
        }

        $lines = $tender->commitmentNotes->flatMap->items;
        $margins = [];

        if ($see->financials) {
            foreach ($lines as $line) {
                $margins[$line->getKey()] = $line->purchase?->margin($line);
            }
        }

        $fullyCommitted = $won->filter(fn ($i) => ($committed[$i->getKey()] ?? 0) >= $i->wonQuantityMilli())->count();
        $withPurchase = $lines->filter(fn ($l) => $l->purchase !== null);
        $steps = PostSaleProgress::steps(
            $won->count(), $fullyCommitted, $tender->commitmentNotes->count(), $lines->count(), $withPurchase->count(),
            $withPurchase->filter(fn ($l) => $l->purchase->estimated_tax_pct !== null)->count(),
        );

        return view('post-sale.show', [
            'see' => $see,
            'steps' => $steps,
            'margins' => $margins,
            'consolidated' => $see->financials ? MarginCalculator::consolidate($lines->map(fn ($l) => $margins[$l->getKey()] ?? null)->values()->all()) : null,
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
}
