<?php

namespace App\Support\PostSale;

/**
 * Resultado R4–R8 de um item de empenho. Campos da margem calculada ficam nulos sem tributo estimado.
 */
final class ItemMargin
{
    public function __construct(
        public readonly int $saleCents,
        public readonly int $productCents,
        public readonly int $costCents,
        public readonly int $grossMarginCents,
        public readonly int $grossMarginBp,
        public readonly ?int $estimatedTaxCents,
        public readonly ?int $calculatedMarginCents,
        public readonly ?int $calculatedMarginBp,
        public readonly ?int $estimatedTaxBp = null,
    ) {}

    public function hasCalculated(): bool
    {
        return $this->calculatedMarginCents !== null;
    }
}
