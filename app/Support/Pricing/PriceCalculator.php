<?php

namespace App\Support\Pricing;

use App\Enums\PriceVerdict;
use App\Support\Money;
use OverflowException;

/**
 * Fórmula da ADR-0007, só com inteiros (M4, 2.1). Função pura: sem banco, sem auth.
 * Valor final = ceilDiv (teto ao centavo, decisão P3); as demais saídas = roundDiv (meio-para-cima).
 * Espelho em JS: resources/js/pricing.js (mesmos vetores em tests/Fixtures/price-calculator-cases.json).
 */
final class PriceCalculator
{
    public const BASIS = 10000;

    /** Limite de decimal(14,2), em centavos. */
    public const MAX_FINAL_CENTS = 99999999999999;

    public const VERSION = 1;

    public static function calculate(PriceInput $input): PriceResult
    {
        if ($input->costCents <= 0) {
            throw new InvalidPriceInput('cost');
        }

        if ($input->referenceCents !== null && $input->referenceCents <= 0) {
            throw new InvalidPriceInput('reference_price');
        }

        if ($input->quantityMilli <= 0) {
            throw new InvalidPriceInput('quantity');
        }

        $divisor = self::BASIS - $input->taxBp - $input->marginBp;

        if ($divisor <= 0) {
            throw new InvalidPriceInput('margin_pct');
        }

        $base = $input->costCents + $input->freightCents;

        try {
            $final = Money::ceilDiv($base * self::BASIS, $divisor);
        } catch (OverflowException) {
            throw new PriceOutOfRange;
        }

        if ($final > self::MAX_FINAL_CENTS) {
            throw new PriceOutOfRange;
        }

        $taxAtFinal = Money::roundDiv($final * $input->taxBp, self::BASIS);
        $reference = $input->referenceCents;

        $taxAtReference = $netMargin = $netBp = $netTotal = null;
        $verdict = null;

        if ($reference !== null) {
            $taxAtReference = Money::roundDiv($reference * $input->taxBp, self::BASIS);
            $netMargin = $reference - $base - $taxAtReference;
            $netBp = Money::roundDiv($netMargin * self::BASIS, $reference);
            $netTotal = Money::multiplyMilli($netMargin, $input->quantityMilli);
            $verdict = $netBp >= $input->marginBp ? PriceVerdict::WorthIt : PriceVerdict::NotWorthIt;
        }

        return new PriceResult(
            input: $input,
            finalCents: $final,
            taxAtFinalCents: $taxAtFinal,
            marginAtFinalCents: $final - $base - $taxAtFinal,
            finalTotalCents: Money::multiplyMilli($final, $input->quantityMilli),
            taxAtReferenceCents: $taxAtReference,
            netMarginCents: $netMargin,
            netMarginBp: $netBp,
            netMarginTotalCents: $netTotal,
            verdict: $verdict,
        );
    }
}
