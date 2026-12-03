<?php

namespace App\Support\Pricing;

use App\Enums\PriceVerdict;
use App\Support\Money;

/**
 * Saídas da calculadora (centavos, bp). Sem referência: tudo que depende dela e o veredito são null.
 */
final class PriceResult
{
    public function __construct(
        public readonly PriceInput $input,
        public readonly int $finalCents,
        public readonly int $taxAtFinalCents,
        public readonly int $marginAtFinalCents,
        public readonly int|float|null $finalTotalCents,
        public readonly ?int $taxAtReferenceCents,
        public readonly ?int $netMarginCents,
        public readonly ?int $netMarginBp,
        public readonly int|float|null $netMarginTotalCents,
        public readonly ?PriceVerdict $verdict,
    ) {}

    /**
     * Frete por unidade (centavos) = frete total ÷ quantidade, só para exibir a composição do valor final (A01).
     */
    public function freightPerUnitCents(): int
    {
        return Money::roundDiv($this->input->freightCents * 1000, $this->input->quantityMilli);
    }
}
