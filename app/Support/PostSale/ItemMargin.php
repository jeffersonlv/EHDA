<?php

namespace App\Support\PostSale;

/**
 * Resultado R4–R9 e R12 de um item de empenho. Campos da margem calculada ficam nulos sem tributo estimado; os da tributada, sem tributo real da NF.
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
        public readonly ?int $actualTaxCents = null,
        public readonly ?int $taxedMarginCents = null,
        public readonly ?int $taxedMarginBp = null,
        public readonly ?int $actualTaxBp = null,
        public readonly ?int $deltaCents = null,
        public readonly ?int $deltaBp = null,
    ) {}

    public function hasTaxed(): bool
    {
        return $this->taxedMarginCents !== null;
    }

    /**
     * R12 vale só para o item que tem as duas margens (B ∩ C).
     */
    public function hasDelta(): bool
    {
        return $this->deltaCents !== null;
    }

    public function hasCalculated(): bool
    {
        return $this->calculatedMarginCents !== null;
    }
}
