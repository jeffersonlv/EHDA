<?php

namespace App\Support\PostSale;

use App\Support\Money;

/**
 * R3/R13 (M5a, 2.1): aritmética da nota de empenho, em inteiros e sem banco.
 */
final class CommitmentArithmetic
{
    /**
     * R13: soma das outras quantidades empenhadas do item + a nova ≤ quantidade vencida (milésimos).
     * A linha em edição NÃO entra em $others. Devolve o que resta para empenhar (milésimos).
     *
     * @param  list<string>  $others
     *
     * @throws PostSaleException invalid_input (quantidade ≤ 0 ou com mais de 3 casas) ou exceeds_awarded
     */
    public static function remaining(string $awardedQuantity, array $others, string $quantity): int
    {
        $new = Money::quantityToMilli($quantity);
        $awarded = Money::quantityToMilli($awardedQuantity);

        if ($new === null || $new < 1 || $awarded === null) {
            throw new PostSaleException(PostSaleException::INVALID_INPUT);
        }

        $used = 0;

        foreach ($others as $other) {
            $used += Money::quantityToMilli($other) ?? throw new PostSaleException(PostSaleException::INVALID_INPUT);
        }

        if ($used + $new > $awarded) {
            throw new PostSaleException(PostSaleException::EXCEEDS_AWARDED, max(0, $awarded - $used));
        }

        return $awarded - $used - $new;
    }

    /**
     * R3: valor do empenho = soma dos valores dos itens (já arredondados), até o limite de decimal(14,2).
     *
     * @param  list<int>  $itemCents
     *
     * @throws PostSaleException out_of_range
     */
    public static function noteAmount(array $itemCents): int
    {
        $sum = array_sum($itemCents);

        if ($sum > AwardedTotal::MAX_CENTS) {
            throw new PostSaleException(PostSaleException::OUT_OF_RANGE);
        }

        return $sum;
    }
}
