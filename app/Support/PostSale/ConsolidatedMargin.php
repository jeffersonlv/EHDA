<?php

namespace App\Support\PostSale;

/**
 * R10–R12: somas de valores já arredondados por item. Conjunto A (bruta) = itens com compra;
 * B ⊆ A (calculada) = com tributo estimado; C ⊆ A com tributo real (NF); B ∩ C com os dois (Δ). Valores nulos quando o conjunto está vazio.
 */
final class ConsolidatedMargin
{
    public function __construct(
        public readonly int $totalItems,
        public readonly int $grossCount,
        public readonly int $calculatedCount,
        public readonly ?int $grossSaleCents,
        public readonly ?int $grossCostCents,
        public readonly ?int $grossMarginCents,
        public readonly ?int $grossMarginBp,
        public readonly ?int $calculatedSaleCents,
        public readonly ?int $estimatedTaxCents,
        public readonly ?int $calculatedMarginCents,
        public readonly ?int $calculatedMarginBp,
        public readonly ?int $effectiveEstimatedTaxBp,
        public readonly int $taxedCount = 0,
        public readonly ?int $taxedSaleCents = null,
        public readonly ?int $actualTaxCents = null,
        public readonly ?int $taxedMarginCents = null,
        public readonly ?int $taxedMarginBp = null,
        public readonly ?int $effectiveActualTaxBp = null,
        public readonly int $deltaCount = 0,
        public readonly ?int $deltaCents = null,
        public readonly ?int $deltaBp = null,
    ) {}
}
