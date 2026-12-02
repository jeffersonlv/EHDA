<?php

namespace App\Http\Controllers;

use App\Enums\Module;
use App\Enums\TenderItemResult;
use App\Http\Requests\PostSale\InformResultRequest;
use App\Models\AuditLog;
use App\Models\CommitmentNoteItem;
use App\Models\Tender;
use App\Services\Permissions\PermissionResolver;
use App\Services\PostSale\TenderResultService;
use App\Support\Money;
use App\Support\OldInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Resultado por item (M5a): aba Resultado (resumo + histórico), página "Informar resultado" e gravação.
 * Regras no TenderResultService; aqui só autoriza, valida e redireciona.
 */
class TenderResultController extends Controller
{
    public function show(Request $request, Tender $tender): View
    {
        $this->authorize('viewResult', $tender);

        $tender->load(['publicBody', 'items.product', 'items.informedBy:id,name']);

        return view('post-sale.result', [
            'tender' => $tender,
            'company' => $request->user()->company,
            'informed' => $tender->items->filter->isLocked()->count(),
            'canSeeProducts' => app(PermissionResolver::class)->allows($request->user(), Module::Products),
            'history' => $this->history($tender),
        ]);
    }

    public function edit(Request $request, Tender $tender): View
    {
        $this->authorize('updateResult', $tender);

        $tender->load(['publicBody', 'items.product']);

        return view('post-sale.result-form', [
            'tender' => $tender,
            'company' => $request->user()->company,
            'informed' => $tender->items->filter->isLocked()->count(),
            'canSeeProducts' => app(PermissionResolver::class)->allows($request->user(), Module::Products),
            'sessionPassed' => $tender->sessionPassed(),
            'lockedIds' => CommitmentNoteItem::query()->whereIn('tender_item_id', $tender->items->modelKeys())->pluck('tender_item_id')->flip()->all(),
        ]);
    }

    public function update(InformResultRequest $request, Tender $tender, TenderResultService $service): RedirectResponse
    {
        $this->authorize('updateResult', $tender);

        if ($request->applyingToAll()) {
            return $this->applyToAll($request, $tender);
        }

        $changed = $service->inform($tender, $request->validated('items'), $request->user());

        return redirect()->route('tenders.results.show', $tender)
            ->with('status', $changed === 0 ? __('post_sale.result.flash_unchanged') : trans_choice('post_sale.result.flash_saved', $changed, ['count' => $changed]));
    }

    /**
     * "Aplicar a todos" sem JS (plano 2.6.6): só reexibe a tela com os itens elegíveis no resultado escolhido.
     * Não grava; itens de venceu com empenho (travados) ficam de fora.
     */
    private function applyToAll(InformResultRequest $request, Tender $tender): RedirectResponse
    {
        $tender->load('items');
        $locked = CommitmentNoteItem::query()->whereIn('tender_item_id', $tender->items->modelKeys())->pluck('tender_item_id')->flip();
        $input = $request->input('items');
        $sent = collect(is_array($input) ? $input : [])->filter(fn ($row) => is_array($row))
            ->map(fn ($row) => OldInput::scalars($row, ['uuid', 'result', 'position', 'awarded_unit_price']))->keyBy('uuid');
        $target = TenderItemResult::from((string) $request->input('apply_all'));

        $rows = $tender->items->map(function ($item) use ($sent, $locked, $target) {
            $row = $sent->get($item->uuid, []);
            $own = $locked->has($item->getKey()) ? ($row['result'] ?? $item->result->value) : $target->value;

            return [
                'uuid' => $item->uuid,
                'result' => $own,
                'position' => $row['position'] ?? $item->position,
                'awarded_unit_price' => $row['awarded_unit_price'] ?? ($item->awarded_unit_price === null ? '' : Money::input((string) $item->awarded_unit_price)),
            ];
        })->values()->all();

        return redirect()->route('tenders.results.edit', $tender)->withInput(['items' => $rows]);
    }

    /**
     * Histórico do resultado (P15): cadastro, mudanças de status e resultados informados, de audit_logs.
     * Primeiro corte se o orçamento apertar; a aba continua com o resumo por item.
     *
     * @return Collection<int, AuditLog>
     */
    private function history(Tender $tender)
    {
        return AuditLog::query()
            ->with('user:id,name')
            ->where('company_id', $tender->company_id)
            ->where('subject_type', Tender::class)
            ->where('subject_id', $tender->getKey())
            ->whereIn('action', ['tenders.created', 'tenders.status_changed', 'tenders.results_informed'])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(50)
            ->get();
    }
}
