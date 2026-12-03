<?php

namespace App\Support\PostSale;

use App\Support\Money;

/**
 * Entrada do cálculo de margem de um item de empenho (M5b, 2.1), tudo em inteiros: centavos, milésimos e bp.
 * $estimatedTaxBp nulo = sem tributo estimado (margem calculada indisponível); $actualTaxBp nulo = NF sem tributo real
 * (margem tributada indisponível, A03).
 */
final class ItemMarginInput
{
    public function __construct(
        public readonly int $saleUnitCents,
        public readonly int $quantityMilli,
        public readonly int $unitCostCents,
        public readonly int $freightCents,
        public readonly ?int $estimatedTaxBp,
        public readonly ?int $actualTaxBp = null,
    ) {}

    /**
     * Textos decimais (pt-BR ou com ponto): nunca arredonda; mais casas ou lixo é invalid_input.
     *
     * @throws PostSaleException
     */
    public static function fromStrings(string $saleUnitPrice, string $quantity, string $unitCost, string $freight, ?string $estimatedTaxPct, ?string $actualTaxPct = null): self
    {
        $sale = Money::scaled($saleUnitPrice, 2);
        $milli = Money::quantityToMilli($quantity);
        $cost = Money::scaled($unitCost, 2);
        $freightCents = Money::scaled($freight, 2);
        $tax = $estimatedTaxPct === null || $estimatedTaxPct === '' ? null : Money::percentToBasisPoints($estimatedTaxPct);

        $actual = $actualTaxPct === null || $actualTaxPct === '' ? null : Money::percentToBasisPoints($actualTaxPct);

        if ($sale === null || $milli === null || $cost === null || $freightCents === null || ($estimatedTaxPct !== null && $estimatedTaxPct !== '' && $tax === null)
            || ($actualTaxPct !== null && $actualTaxPct !== '' && $actual === null)) {
            throw new PostSaleException(PostSaleException::INVALID_INPUT);
        }

        return new self($sale, $milli, $cost, $freightCents, $tax, $actual);
    }
}
