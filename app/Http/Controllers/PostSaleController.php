<?php

namespace App\Http\Controllers;

use App\Enums\Module;
use App\Models\Tender;
use App\Services\Permissions\PermissionResolver;
use App\Support\DecimalQuantity;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Aba Pós-venda (M5a): tela bloqueada sem item vencido (200) ou o passo "Nota de empenho".
 * Compra, nota fiscal e margem entram no M5b.
 */
class PostSaleController extends Controller
{
    public function show(Request $request, Tender $tender): View
    {
        $this->authorize('viewPostSale', $tender);

        $tender->load(['publicBody', 'items.product', 'commitmentNotes.items']);

        $won = $tender->items->filter->isWon();
        $committed = [];

        foreach ($tender->commitmentNotes as $note) {
            foreach ($note->items as $line) {
                $committed[$line->tender_item_id] = ($committed[$line->tender_item_id] ?? 0) + DecimalQuantity::toThousandths((string) $line->quantity);
            }
        }

        return view('post-sale.show', [
            'tender' => $tender,
            'company' => $request->user()->company,
            'informed' => $tender->items->filter->isLocked()->count(),
            'canSeeProducts' => app(PermissionResolver::class)->allows($request->user(), Module::Products),
            'won' => $won,
            'lost' => $tender->items->reject->isWon(),
            'committed' => $committed,
            'hasRemaining' => $won->contains(fn ($i) => ($committed[$i->getKey()] ?? 0) < $i->wonQuantityMilli()),
        ]);
    }
}
