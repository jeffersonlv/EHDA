<?php

namespace App\Support\Finance;

/**
 * Movimento do MRR entre dois fechamentos (RF4). Cada assinatura cai numa só categoria,
 * e a soma dos movimentos fecha com a variação do MRR.
 */
final class MrrMovements
{
    /**
     * @param  iterable<array{before: int, after: int}>  $pairs  MRR de cada assinatura no início e no fim do período
     * @return array{new: int, expansion: int, contraction: int, churn: int, delta: int}
     */
    public static function summarize(iterable $pairs): array
    {
        $totals = ['new' => 0, 'expansion' => 0, 'contraction' => 0, 'churn' => 0, 'delta' => 0];

        foreach ($pairs as $pair) {
            $before = (int) $pair['before'];
            $after = (int) $pair['after'];
            $totals['delta'] += $after - $before;

            $kind = self::kind($before, $after);

            if ($kind !== null) {
                $totals[$kind] += $after - $before;
            }
        }

        return $totals;
    }

    public static function kind(int $before, int $after): ?string
    {
        return match (true) {
            $before === 0 && $after > 0 => 'new',
            $before > 0 && $after === 0 => 'churn',
            $after > $before && $before > 0 => 'expansion',
            $after > 0 && $after < $before => 'contraction',
            default => null,
        };
    }
}
