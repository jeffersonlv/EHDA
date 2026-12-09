<?php

namespace App\Support\Finance;

use Carbon\CarbonImmutable;

/**
 * Ocorrências de uma saída no mês (RF13). Dia 29, 30 ou 31 cai no último dia do mês quando ele é menor.
 */
final class ExpenseRecurrence
{
    /**
     * Data da ocorrência da saída no mês informado (YYYY-MM), ou null se não cai nele.
     */
    public static function occurrenceIn(CarbonImmutable $incurredOn, string $recurrence, ?CarbonImmutable $recursUntil, string $month): ?CarbonImmutable
    {
        $first = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();

        if ($first->lt($incurredOn->startOfMonth())) {
            return null;
        }

        return match ($recurrence) {
            'once' => $first->equalTo($incurredOn->startOfMonth()) ? $incurredOn : null,
            'monthly' => self::clamped($incurredOn, $first, $recursUntil),
            'annual' => $first->month === $incurredOn->month ? self::clamped($incurredOn, $first, $recursUntil) : null,
            default => throw new \InvalidArgumentException("Recorrência desconhecida: {$recurrence}"),
        };
    }

    private static function clamped(CarbonImmutable $incurredOn, CarbonImmutable $first, ?CarbonImmutable $recursUntil): ?CarbonImmutable
    {
        $day = min($incurredOn->day, $first->daysInMonth);
        $date = $first->setDay($day);

        if ($recursUntil !== null && $date->gt($recursUntil)) {
            return null;
        }

        return $date;
    }
}
