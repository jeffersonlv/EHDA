<?php

namespace App\Support\Finance;

/**
 * Projeção determinística de MRR (RF7, RF14 na parte de MRR): a cada mês perde o churn e soma as novas assinaturas.
 */
final class Projection
{
    /** @return list<int> MRR de cada um dos próximos meses, em centavos */
    public static function series(int $startMrrCents, int $churnBp, int $newPerMonth, int $ticketCents, int $months): array
    {
        $series = [];
        $mrr = $startMrrCents;

        for ($i = 0; $i < $months; $i++) {
            $mrr = Money::roundDiv($mrr * (10000 - $churnBp), 10000) + $newPerMonth * $ticketCents;
            $series[] = $mrr;
        }

        return $series;
    }
}
