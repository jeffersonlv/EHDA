<?php

namespace App\Support\PostSale;

use App\Support\Money;

/**
 * R4–R12 (M5b/A03, 2.1), conjuntos A, B, C e B ∩ C. Função pura: sem banco, sem usuário. Só inteiros e Money
 * (meio-para-cima simétrico).
 */
final class MarginCalculator
{
    /**
     * @throws PostSaleException out_of_range (estouro) ou zero_value (venda abaixo de 1 centavo)
     */
    public static function item(ItemMarginInput $in): ItemMargin
    {
        $sale = Money::multiplyMilli($in->saleUnitCents, $in->quantityMilli);
        $product = Money::multiplyMilli($in->unitCostCents, $in->quantityMilli);

        if ($sale === null || $product === null || $sale > AwardedTotal::MAX_CENTS || $product > AwardedTotal::MAX_CENTS) {
            throw new PostSaleException(PostSaleException::OUT_OF_RANGE);
        }

        if ($sale < 1) {
            throw new PostSaleException(PostSaleException::ZERO_VALUE);
        }

        $cost = $product + $in->freightCents;
        $gross = $sale - $cost;
        $tax = $in->estimatedTaxBp === null ? null : Money::roundDiv($sale * $in->estimatedTaxBp, 10_000);
        $calculated = $tax === null ? null : $gross - $tax;
        // R9: tributo real sobre a venda (V da NF é igual a S, o empenho fica travado depois da NF).
        $actual = $in->actualTaxBp === null ? null : Money::roundDiv($sale * $in->actualTaxBp, 10_000);
        $taxed = $actual === null ? null : $gross - $actual;
        $calculatedBp = $calculated === null ? null : self::bp($calculated, $sale);
        $taxedBp = $taxed === null ? null : self::bp($taxed, $sale);

        return new ItemMargin(
            $sale, $product, $cost, $gross, self::bp($gross, $sale),
            $tax, $calculated, $calculatedBp,
            $in->estimatedTaxBp,
            $actual, $taxed, $taxedBp, $in->actualTaxBp,
            $calculated === null || $taxed === null ? null : $taxed - $calculated,
            $calculatedBp === null || $taxedBp === null ? null : $taxedBp - $calculatedBp,
        );
    }

    /**
     * @param  list<?ItemMargin>  $items  null = item de empenho sem compra (fica fora de A)
     */
    public static function consolidate(array $items): ConsolidatedMargin
    {
        $a = array_values(array_filter($items));
        $b = array_values(array_filter($a, fn (ItemMargin $i) => $i->hasCalculated()));

        $sum = fn (array $set, callable $get): int => array_sum(array_map($get, $set));
        $grossSale = $sum($a, fn (ItemMargin $i) => $i->saleCents);
        $gross = $sum($a, fn (ItemMargin $i) => $i->grossMarginCents);
        $calcSale = $sum($b, fn (ItemMargin $i) => $i->saleCents);
        $tax = $sum($b, fn (ItemMargin $i) => $i->estimatedTaxCents);
        $calc = $sum($b, fn (ItemMargin $i) => $i->calculatedMarginCents);
        // C ⊆ A (com tributo real) e B ∩ C (com os dois): R9, R11 real e R12.
        $c = array_values(array_filter($a, fn (ItemMargin $i) => $i->hasTaxed()));
        $d = array_values(array_filter($c, fn (ItemMargin $i) => $i->hasCalculated()));
        $taxedSale = $sum($c, fn (ItemMargin $i) => $i->saleCents);
        $actualTax = $sum($c, fn (ItemMargin $i) => $i->actualTaxCents);
        $taxed = $sum($c, fn (ItemMargin $i) => $i->taxedMarginCents);
        $deltaSale = $sum($d, fn (ItemMargin $i) => $i->saleCents);
        $deltaTaxed = $sum($d, fn (ItemMargin $i) => $i->taxedMarginCents);
        $deltaCalc = $sum($d, fn (ItemMargin $i) => $i->calculatedMarginCents);

        return new ConsolidatedMargin(
            count($items), count($a), count($b),
            $a === [] ? null : $grossSale,
            $a === [] ? null : $sum($a, fn (ItemMargin $i) => $i->costCents),
            $a === [] ? null : $gross,
            $a === [] ? null : self::bp($gross, $grossSale),
            $b === [] ? null : $calcSale,
            $b === [] ? null : $tax,
            $b === [] ? null : $calc,
            $b === [] ? null : self::bp($calc, $calcSale),
            $b === [] ? null : self::bp($tax, $calcSale),
            count($c),
            $c === [] ? null : $taxedSale,
            $c === [] ? null : $actualTax,
            $c === [] ? null : $taxed,
            $c === [] ? null : self::bp($taxed, $taxedSale),
            $c === [] ? null : self::bp($actualTax, $taxedSale),
            count($d),
            $d === [] ? null : $deltaTaxed - $deltaCalc,
            $d === [] ? null : self::bp($deltaTaxed, $deltaSale) - self::bp($deltaCalc, $deltaSale),
        );
    }

    /**
     * R7: percentual em bp sobre a venda, calculado sobre o valor monetário já arredondado.
     */
    private static function bp(int $cents, int $sale): int
    {
        return Money::roundDiv($cents * 10_000, $sale);
    }
}
