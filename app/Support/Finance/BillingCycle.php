<?php

namespace App\Support\Finance;

/**
 * Ciclos de cobrança e o MRR mensalizado de um valor (RF1).
 */
final class BillingCycle
{
    public const CYCLES = ['monthly', 'quarterly', 'semiannual', 'annual'];

    public static function months(string $cycle): int
    {
        return match ($cycle) {
            'monthly' => 1,
            'quarterly' => 3,
            'semiannual' => 6,
            'annual' => 12,
            default => throw new \InvalidArgumentException("Ciclo desconhecido: {$cycle}"),
        };
    }

    /** Valor mensal equivalente, em centavos, meio para cima. */
    public static function monthlyCents(int $amountCents, string $cycle): int
    {
        return Money::roundDiv($amountCents, self::months($cycle));
    }
}
