<?php

namespace App\Support\Finance;

/**
 * Churn em pontos-base. Base zero devolve 0, sem erro de divisão (caso 5 do A06).
 */
final class ChurnRate
{
    public static function bp(int $lost, int $start): int
    {
        return $start <= 0 ? 0 : Money::roundDiv($lost * 10000, $start);
    }
}
