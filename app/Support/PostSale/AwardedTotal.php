<?php

namespace App\Support\PostSale;

use App\Support\Money;

/**
 * R1/R2 (M5a, 2.1): total adjudicado do item e valor do item de empenho = valor unitário × quantidade,
 * em centavos, meio-para-cima (Money::multiplyMilli). Função pura: sem banco, sem usuário.
 * Entradas nunca são arredondadas: mais de 2 casas no preço ou 3 na quantidade é invalid_input.
 */
final class AwardedTotal
{
    /** Teto de decimal(14,2) em centavos. */
    public const MAX_CENTS = 99_999_999_999_999;

    /**
     * @throws PostSaleException
     */
    public static function cents(string $unitPrice, string $quantity): int
    {
        $price = Money::scaled(Money::parse($unitPrice), 2);
        $milli = Money::quantityToMilli($quantity);

        if ($price === null || $milli === null) {
            throw new PostSaleException(PostSaleException::INVALID_INPUT);
        }

        $total = Money::multiplyMilli($price, $milli);

        if ($total === null || $total > self::MAX_CENTS) {
            throw new PostSaleException(PostSaleException::OUT_OF_RANGE);
        }

        if ($total < 1) {
            throw new PostSaleException(PostSaleException::ZERO_VALUE);
        }

        return $total;
    }
}
