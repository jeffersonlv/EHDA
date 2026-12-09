<?php

namespace App\Support\Finance;

use Carbon\CarbonImmutable;

/**
 * Caixa contratado por mês (A06b): cada contrato cai no dia da renovação e repete a cada ciclo.
 * Mensal, trimestral, semestral e anual usam o mesmo caminho. Sem churn: é o que já está agendado.
 */
final class CashProjection
{
    /**
     * @param  list<array{amount_cents: int, cycle: string, next_renewal: string}>  $contracts  próxima renovação em YYYY-MM-DD
     * @return list<int> caixa de cada mês, a partir de $fromMonth (YYYY-MM), em centavos
     */
    public static function series(array $contracts, string $fromMonth, int $months): array
    {
        $start = CarbonImmutable::createFromFormat('Y-m-d', $fromMonth.'-01', 'UTC')->startOfMonth();
        $end = $start->addMonthsNoOverflow($months);
        $series = array_fill(0, $months, 0);

        foreach ($contracts as $contract) {
            $step = BillingCycle::months($contract['cycle']);
            $renewal = CarbonImmutable::createFromFormat('Y-m-d', $contract['next_renewal'], 'UTC');

            // Renovações anteriores ao horizonte não entram; a data avança no mesmo ciclo.
            while ($renewal->lt($start)) {
                $renewal = $renewal->addMonthsNoOverflow($step);
            }

            while ($renewal->lt($end)) {
                $index = ($renewal->year - $start->year) * 12 + ($renewal->month - $start->month);
                $series[$index] += (int) $contract['amount_cents'];
                $renewal = $renewal->addMonthsNoOverflow($step);
            }
        }

        return $series;
    }
}
