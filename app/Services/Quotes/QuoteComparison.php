<?php

namespace App\Services\Quotes;

use App\Models\Company;
use App\Models\Quote;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Comparativo por produto (plano 2.5), função pura sobre os orçamentos de UM produto.
 *
 * Linhas: o respondido mais recente de cada fornecedor (dentro do período) + todos os aguardando.
 * Custo total = preço × Q + frete, em centavos; frete nulo = sem custo total e fora do menor custo.
 * Selos ("menor") só entre respondidos e só com 2 ou mais; empate = selo para todos os empatados.
 */
final class QuoteComparison
{
    /**
     * @param  Collection<int, Quote>  $quotes  orçamentos do produto (qualquer status)
     * @param  string|null  $quantity  Q do custo total (decimal com ponto); null = sem custo total
     * @param  string  $period  'all', '30' ou '60' (dias, por answered_at)
     * @return array{
     *     rows: list<array{quote: Quote, total: ?int, lowest_price: bool, lowest_cost: bool, lowest_lead: bool, freight_missing: bool, other_quantity: bool}>,
     *     badges: bool, answered: int, total: int, waiting: int, oldest_waiting_days: ?int,
     *     best_cost: ?array{total: int, per_unit: ?int, rows: list<Quote>},
     *     best_lead: ?array{days: int, rows: list<Quote>}
     * }
     */
    public static function build(Collection $quotes, ?string $quantity, Company $company, string $period = 'all'): array
    {
        $since = in_array($period, ['30', '60'], true) ? $company->today()->subDays((int) $period)->toDateString() : null;

        $answered = $quotes
            ->filter(fn (Quote $q) => $q->isAnswered() && ($since === null || $q->answered_at->toDateString() >= $since))
            ->sort(fn (Quote $a, Quote $b) => [$b->answered_at->toDateString(), $b->number] <=> [$a->answered_at->toDateString(), $a->number])
            ->unique('supplier_id')
            ->values();

        $awaiting = $quotes->filter(fn (Quote $q) => ! $q->isAnswered())
            ->sort(fn (Quote $a, Quote $b) => [$a->requested_at->toDateString(), $a->number] <=> [$b->requested_at->toDateString(), $b->number])
            ->values();

        $rows = $answered->map(function (Quote $q) use ($quantity) {
            $total = $quantity === null ? null : $q->totalCostCents($quantity);

            return [
                'quote' => $q,
                'total' => $total,
                'lowest_price' => false,
                'lowest_cost' => false,
                'lowest_lead' => false,
                'freight_missing' => $q->freight === null,
                'other_quantity' => $quantity !== null && abs((float) $q->reference_quantity - (float) $quantity) > 0.0005,
            ];
        })->all();

        $price = fn (array $r) => Money::toCents((string) $r['quote']->price);
        $lead = fn (array $r) => $r['quote']->lead_time_days;

        $minPrice = self::min($rows, $price);
        $minCost = self::min($rows, fn (array $r) => $r['total']);
        $minLead = self::min($rows, $lead);
        $badges = count($rows) >= 2;

        foreach ($rows as &$row) {
            $row['lowest_price'] = $badges && $minPrice !== null && $price($row) === $minPrice;
            $row['lowest_cost'] = $badges && $minCost !== null && $row['total'] === $minCost;
            $row['lowest_lead'] = $badges && $minLead !== null && $lead($row) === $minLead;
        }
        unset($row);

        usort($rows, fn (array $a, array $b) => [$a['total'] ?? PHP_INT_MAX, $price($a), $lead($a) ?? PHP_INT_MAX, $a['quote']->number]
            <=> [$b['total'] ?? PHP_INT_MAX, $price($b), $lead($b) ?? PHP_INT_MAX, $b['quote']->number]);

        $waiting = [];

        foreach ($awaiting as $q) {
            $waiting[] = ['quote' => $q, 'total' => null, 'lowest_price' => false, 'lowest_cost' => false, 'lowest_lead' => false, 'freight_missing' => false, 'other_quantity' => false];
        }

        $bestCost = null;

        if ($minCost !== null) {
            $bestCost = [
                'total' => $minCost,
                'per_unit' => $quantity === null ? null : self::perUnit($minCost, $quantity),
                'rows' => array_values(array_map(fn (array $r) => $r['quote'], array_filter($rows, fn (array $r) => $r['total'] === $minCost))),
            ];
        }

        $bestLead = $minLead === null ? null : [
            'days' => $minLead,
            'rows' => array_values(array_map(fn (array $r) => $r['quote'], array_filter($rows, fn (array $r) => $lead($r) === $minLead))),
        ];

        return [
            'rows' => [...$rows, ...$waiting],
            'badges' => $badges,
            'answered' => count($rows),
            'total' => count($rows) + count($waiting),
            'waiting' => count($waiting),
            'oldest_waiting_days' => $awaiting->isEmpty() ? null : $awaiting->first()->waitingDays($company),
            'best_cost' => $bestCost,
            'best_lead' => $bestLead,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private static function min(array $rows, callable $value): ?int
    {
        $values = array_filter(array_map($value, $rows), fn ($v) => $v !== null);

        return $values === [] ? null : min($values);
    }

    /**
     * Custo por unidade com frete: total ÷ Q, arredondado ao centavo (null em estouro ou Q zero).
     */
    private static function perUnit(int $totalCents, string $quantity): ?int
    {
        [$int, $frac] = array_pad(explode('.', $quantity), 2, '');
        $milli = ((int) $int) * 1000 + (int) str_pad(substr($frac, 0, 3), 3, '0');

        if ($milli <= 0 || $totalCents > intdiv(PHP_INT_MAX, 2000)) {
            return null;
        }

        return intdiv($totalCents * 2000 + $milli, 2 * $milli);
    }
}
