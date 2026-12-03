<?php

namespace App\Services\Pricing;

use App\Models\PriceSimulation;
use App\Models\Quote;
use App\Models\TenderItem;
use App\Models\User;
use App\Services\DeletionGuard;
use App\Support\Money;
use App\Support\Pricing\PriceCalculator;
use App\Support\Pricing\PriceDraft;
use App\Support\Pricing\PriceInput;
use App\Support\Pricing\SimulationVisibility;
use Illuminate\Support\Facades\DB;

/**
 * Simulações da calculadora (M4): pré-preenchimento pelas origens, gravação com recálculo no servidor
 * (valores de resultado enviados pelo cliente nunca são lidos) e exclusão segura.
 */
class PriceSimulationService
{
    public function __construct(private readonly DeletionGuard $guard) {}

    /**
     * Resolve as origens NO ESCOPO da empresa e respeitando a visibilidade (3.6). Origem inexistente,
     * de outra empresa ou de módulo sem "Ver" é ignorada sem mensagem (não revela existência).
     */
    public function prefill(?string $quoteUuid, ?string $itemUuid, SimulationVisibility $see): PriceDraft
    {
        $values = ['cost' => '', 'freight' => '', 'tax_pct' => '', 'margin_pct' => '', 'reference_price' => '', 'quantity' => '1'];
        $notices = [];
        $quote = null;
        $freightHint = null;
        $taxFromQuote = false;

        $item = $see->tenders && $itemUuid !== null
            ? TenderItem::query()->with(['tender:id,uuid,number', 'product:id,uuid,name'])->where('uuid', $itemUuid)->first()
            : null;

        if ($see->quotes && $quoteUuid !== null) {
            $found = Quote::query()->with(['supplier:id,uuid,name', 'product:id,uuid,name', ...($see->tenders ? ['tenderItem.tender:id,uuid,number'] : [])])
                ->where('uuid', $quoteUuid)->first();

            if ($found !== null && ! $found->isAnswered()) {
                $notices[] = __('price_simulations.quote_not_answered');
            } else {
                $quote = $found;
            }
        }

        if ($quote !== null) {
            // O item da URL só vale junto do orçamento se for do mesmo produto; senão, o item do orçamento (se visível).
            $item = $item !== null && $item->product_id === $quote->product_id ? $item : ($see->tenders ? $quote->tenderItem : null);
            $values['cost'] = Money::input((string) $quote->price);
            $values['quantity'] = Money::inputTrim((string) ($item?->quantity ?? $quote->reference_quantity));

            if ($quote->freight === null) {
                $notices[] = __('price_simulations.freight_missing');
            } else {
                $totalCents = Money::toCents((string) $quote->freight);
                // A01: o frete do orçamento já é total e vai como está (sem dividir pela quantidade).
                $values['freight'] = Money::input(Money::fromCents($totalCents));
                $freightHint = $totalCents === 0
                    ? __('price_simulations.freight_included')
                    : __('price_simulations.freight_from_quote', ['total' => Money::format($totalCents)]);

                // REV10-07: o frete total vale para a quantidade cotada; avisa se a do item é outra.
                $quoted = Money::quantityToMilli((string) $quote->reference_quantity);
                $wanted = $item === null ? null : Money::quantityToMilli((string) $item->quantity);

                if ($totalCents > 0 && $quoted !== null && $wanted !== null && $quoted !== $wanted) {
                    $notices[] = __('price_simulations.freight_quantity_differs', ['reference' => Money::formatMilli($quoted), 'quantity' => Money::formatMilli($wanted)]);
                }
            }

            if ($quote->tax_pct !== null) {
                $values['tax_pct'] = Money::inputTrim((string) $quote->tax_pct);
                $taxFromQuote = true;
            }
        } elseif ($item !== null) {
            $values['quantity'] = Money::inputTrim((string) $item->quantity);
        }

        if ($item !== null && $item->reference_price !== null) {
            $values['reference_price'] = Money::input((string) $item->reference_price);
        }

        return new PriceDraft($values, $quote, $item, $notices, $freightHint, $taxFromQuote);
    }

    /**
     * Cria (origens fixadas agora, D5) ou corrige (origens intocadas). Recalcula com o PriceCalculator.
     *
     * @param  array<string, mixed>  $data  title, cost, freight, tax_pct, margin_pct, reference_price, quantity (texto com ponto decimal)
     */
    public function save(PriceSimulation $simulation, array $data, User $user, ?Quote $quote = null, ?TenderItem $item = null, ?PriceSimulation $copyOriginsFrom = null): PriceSimulation
    {
        $input = PriceInput::fromStrings(
            (string) $data['cost'], (string) $data['freight'], (string) $data['tax_pct'], (string) $data['margin_pct'],
            isset($data['reference_price']) ? (string) $data['reference_price'] : null, (string) $data['quantity'],
        );
        $result = PriceCalculator::calculate($input);

        return DB::transaction(function () use ($simulation, $data, $user, $quote, $item, $copyOriginsFrom, $input, $result) {
            $simulation->fill([
                'title' => isset($data['title']) && trim((string) $data['title']) !== '' ? trim((string) $data['title']) : null,
                'cost' => Money::fromCents($input->costCents),
                'freight' => Money::fromCents($input->freightCents),
                'tax_pct' => Money::fromCents($input->taxBp),
                'margin_pct' => Money::fromCents($input->marginBp),
                'reference_price' => $input->referenceCents === null ? null : Money::fromCents($input->referenceCents),
                'quantity' => Money::fromMilli($input->quantityMilli),
            ]);

            if (! $simulation->exists) {
                // REV4-05: copiar o vínculo de uma simulação que o usuário já enxerga não revela dado novo.
                $simulation->forceFill($copyOriginsFrom !== null ? [
                    'quote_id' => $copyOriginsFrom->quote_id,
                    'tender_item_id' => $copyOriginsFrom->tender_item_id,
                    'product_id' => $copyOriginsFrom->product_id,
                    'created_by' => $user->getKey(),
                ] : [
                    'quote_id' => $quote?->getKey(),
                    'tender_item_id' => $item?->getKey(),
                    'product_id' => $quote?->product_id ?? $item?->product_id,
                    'created_by' => $user->getKey(),
                ]);
            }

            $simulation->forceFill([
                'final_price' => Money::fromCents($result->finalCents),
                'net_margin' => $result->netMarginCents === null ? null : Money::fromCents($result->netMarginCents),
                'worth_it' => $result->verdict?->toBool(),
                'calculation_version' => PriceCalculator::VERSION,
                'updated_by' => $user->getKey(),
            ]);
            $simulation->save();

            return $simulation;
        });
    }

    public function delete(PriceSimulation $simulation): void
    {
        $this->guard->delete($simulation);
    }
}
