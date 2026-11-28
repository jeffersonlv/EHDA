<?php

namespace App\Http\Controllers;

use App\Models\Tender;
use Illuminate\View\View;

/**
 * Aba Esclarecimentos (P2: texto livre do edital; lista estruturada depois do MVP).
 */
class TenderClarificationController extends Controller
{
    public function __invoke(Tender $tender): View
    {
        $this->authorize('view', $tender);

        $tender->load(['publicBody', 'items:id,tender_id,result']);

        return view('tenders.clarifications', [
            'tender' => $tender,
            'company' => request()->user()->company,
            'informed' => $tender->items->filter->isLocked()->count(),
        ]);
    }
}
