<?php

namespace App\Services\Tenders;

use App\Enums\TenderItemResult;
use App\Enums\TenderStatus;

/**
 * Regra do status do edital (plano 2.6, ADR-0004/0010) — função pura.
 *
 * | Itens                               | Sessão passou? | Status        |
 * | nenhum item ou algum pending        | não            | scheduled     |
 * | nenhum item ou algum pending        | sim            | pending       |
 * | todos informados, todos won         | qualquer       | won           |
 * | todos informados, ≥ 1 won           | qualquer       | partially_won |
 * | todos informados, nenhum won        | qualquer       | lost          |
 */
final class TenderStatusResolver
{
    /**
     * @param  iterable<TenderItemResult|string>  $results  resultados dos itens (repetidos ou distintos)
     */
    public static function derive(iterable $results, bool $sessionPassed): TenderStatus
    {
        $any = false;
        $anyWon = false;
        $allWon = true;

        foreach ($results as $result) {
            $result = $result instanceof TenderItemResult ? $result : TenderItemResult::from($result);
            $any = true;

            if ($result === TenderItemResult::Pending) {
                return $sessionPassed ? TenderStatus::Pending : TenderStatus::Scheduled;
            }

            $anyWon = $anyWon || $result === TenderItemResult::Won;
            $allWon = $allWon && $result === TenderItemResult::Won;
        }

        if (! $any) {
            return $sessionPassed ? TenderStatus::Pending : TenderStatus::Scheduled;
        }

        return match (true) {
            $allWon => TenderStatus::Won,
            $anyWon => TenderStatus::PartiallyWon,
            default => TenderStatus::Lost,
        };
    }
}
