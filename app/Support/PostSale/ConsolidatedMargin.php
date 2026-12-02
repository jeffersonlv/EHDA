<?php

namespace App\Support\PostSale;

/**
 * R10/R11 (sem NF): somas de valores já arredondados por item. Conjunto A (bruta) = itens com compra;
 * B ⊆ A (calculada) = com tributo estimado. Valores nulos quando o conjunto está vazio.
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
    ) {}
}
