<?php

namespace App\Support\Pricing;

use App\Support\Money;

/**
 * Exemplo numérico do bloco "Como o cálculo é feito" (as 3 etapas com os valores da tela).
 * Espelho: explain() em resources/js/pricing.js (mesmos textos, conferidos nos testes).
 * Sem "Ver" em Margens ($margins false) as etapas 2 e 3 não trazem números de margem (P1).
 */
final class PriceExplanation
{
    /**
     * @return array{step1: string, step2: ?string, step3: ?string}
     */
    public static function steps(PriceResult $r, bool $margins): array
    {
        $i = $r->input;
        $quantity = Money::formatMilli($i->quantityMilli);

        // A01: o frete é total. (custo × quantidade + frete total) ÷ (quantidade × (100% − tributo − margem)).
        $step1 = sprintf(
            '(%s × %s + %s) ÷ (%s × (100%% − %s − %s)) = %s',
            Money::format($i->costCents), $quantity, Money::format($i->freightCents), $quantity, self::typed($i->taxBp), self::typed($i->marginBp),
            Money::format($r->finalCents),
        );

        if ($r->verdict === null || $i->referenceCents === null) {
            return ['step1' => $step1, 'step2' => null, 'step3' => null];
        }

        // Tudo em totais na quantidade: referência × quantidade − (custo × quantidade + frete total) − tributo × quantidade = margem líquida total.
        $shown = fn (int|float|null $cents) => $cents === null || is_float($cents) ? '—' : Money::format($cents);
        $referenceTotal = PriceCalculator::totalOf($i->referenceCents, $i->quantityMilli);
        $costFreightTotal = PriceCalculator::totalOf($i->costCents, $i->quantityMilli) + $i->freightCents;
        $taxTotal = PriceCalculator::totalOf((int) $r->taxAtReferenceCents, $i->quantityMilli);

        $step2 = $margins
            ? sprintf('%s − %s − %s = %s · %s', $shown($referenceTotal), $shown($costFreightTotal), $shown($taxTotal), $shown($r->netMarginTotalCents), Money::formatPercent((int) $r->netMarginBp))
            : null;

        $step3 = $margins
            ? sprintf('%s %s %s → %s', Money::formatPercent((int) $r->netMarginBp), $r->verdict->toBool() ? '≥' : '<', Money::formatPercent($i->marginBp), $r->verdict->label())
            : $r->verdict->label();

        return ['step1' => $step1, 'step2' => $step2, 'step3' => $step3];
    }

    /**
     * Percentual como digitado, sem zeros à direita: 850 → "8,5%".
     */
    public static function typed(int $bp): string
    {
        $frac = rtrim(str_pad((string) ($bp % 100), 2, '0', STR_PAD_LEFT), '0');

        return intdiv($bp, 100).($frac === '' ? '' : ','.$frac).'%';
    }
}
