<?php

namespace App\Support\Finance;

/**
 * Cascata do resultado líquido do mês (RF11, RF12): bruto − taxas − imposto por alíquota − saídas.
 */
final class NetResult
{
    /** @return array{gross: int, fee: int, tax: int, expenses: int, net: int} */
    public static function compute(int $grossCents, int $feeCents, int $taxRateBp, int $expenseCents): array
    {
        $tax = Money::roundDiv($grossCents * $taxRateBp, 10000);

        return [
            'gross' => $grossCents,
            'fee' => $feeCents,
            'tax' => $tax,
            'expenses' => $expenseCents,
            'net' => $grossCents - $feeCents - $tax - $expenseCents,
        ];
    }
}
