<?php

namespace App\Services\Finance;

use App\Models\FinanceSnapshot;
use App\Models\PlatformExpense;
use App\Models\PlatformPayment;
use App\Models\PlatformTaxRule;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Support\Finance\BillingCycle;
use App\Support\Finance\CashProjection;
use App\Support\Finance\ChurnRate;
use App\Support\Finance\ExpenseRecurrence;
use App\Support\Finance\MrrMovements;
use App\Support\Finance\NetResult;
use App\Support\Finance\Projection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Números do financeiro da plataforma (A06a/A06b). Lê só o histórico de assinaturas, pagamentos e saídas:
 * nenhuma consulta aqui toca tabelas de conteúdo das empresas (RF8).
 *
 * Meses são UTC, de dia 1 a fim do mês. Mês fechado vem da fotografia (finance_snapshots) quando existe (RF6).
 */
class FinanceReport
{
    /**
     * MRR de cada empresa no fim do mês informado, com plano e ciclo do último evento até lá.
     *
     * @return array<int, array{company_id: int, mrr: int, plan: ?string, cycle: ?string, subscription_id: int}>
     */
    public function mrrByCompanyAt(CarbonImmutable $endExclusive): array
    {
        $lastIds = SubscriptionEvent::query()
            ->select(DB::raw('MAX(id) as id'))
            ->where('occurred_at', '<', $endExclusive)
            ->groupBy('company_id');

        return SubscriptionEvent::query()
            ->whereIn('id', $lastIds)
            ->get(['id', 'company_id', 'mrr_cents', 'plan', 'cycle', 'subscription_id'])
            ->mapWithKeys(fn (SubscriptionEvent $e) => [$e->company_id => [
                'company_id' => (int) $e->company_id,
                'mrr' => (int) $e->mrr_cents,
                'plan' => $e->plan,
                'cycle' => $e->cycle,
                'subscription_id' => (int) $e->subscription_id,
            ]])
            ->all();
    }

    /**
     * Resumo de um mês. Mês já fechado e gravado devolve a fotografia, que não muda mais.
     *
     * @return array<string, mixed>
     */
    public function month(string $month): array
    {
        $key = $month;

        if ($snapshot = FinanceSnapshot::query()->where('month', $key.'-01')->first()) {
            return $snapshot->data;
        }

        return $this->compute($month);
    }

    /** @return array<string, mixed> */
    public function compute(string $month): array
    {
        $start = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01', 'UTC')->startOfMonth();
        $end = $start->addMonth();
        $prevEnd = $start;

        $before = $this->mrrByCompanyAt($prevEnd);
        $after = $this->mrrByCompanyAt($end);

        $pairs = [];
        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $companyId) {
            $pairs[] = ['before' => $before[$companyId]['mrr'] ?? 0, 'after' => $after[$companyId]['mrr'] ?? 0];
        }

        $byPlan = [];
        $byCycle = [];
        foreach ($after as $row) {
            if ($row['mrr'] > 0) {
                $byPlan[$row['plan']] = ($byPlan[$row['plan']] ?? 0) + $row['mrr'];
                $byCycle[$row['cycle']] = ($byCycle[$row['cycle']] ?? 0) + 1;
            }
        }

        $activeBefore = count(array_filter($before, fn ($r) => $r['mrr'] > 0));
        $lostCount = count(array_filter($pairs, fn ($p) => $p['before'] > 0 && $p['after'] === 0));
        $mrrStart = array_sum(array_column($pairs, 'before'));
        $lostMrr = array_sum(array_map(fn ($p) => $p['before'] > 0 && $p['after'] === 0 ? $p['before'] : 0, $pairs));
        $mrrEnd = array_sum(array_column($pairs, 'after'));
        $activeNow = count(array_filter($after, fn ($r) => $r['mrr'] > 0));

        $payments = PlatformPayment::query()->where('paid_at', '>=', $start)->where('paid_at', '<', $end)->get();
        $gross = (int) $payments->sum('amount_cents');
        $fee = (int) $payments->sum('fee_cents');

        $rule = PlatformTaxRule::query()->where('effective_from', '<=', $start->toDateString())->orderByDesc('effective_from')->orderByDesc('id')->first();
        $rateBp = (int) ($rule?->rate_bp ?? 0);

        $expenses = $this->expensesIn($month);
        $net = NetResult::compute($gross, $fee, $rateBp, $expenses['total']);

        return [
            'month' => $month,
            'mrr_start' => $mrrStart,
            'mrr_end' => $mrrEnd,
            'arr' => $mrrEnd * 12,
            'active_companies' => $activeNow,
            'active_companies_start' => $activeBefore,
            'ticket' => $activeNow > 0 ? intdiv($mrrEnd, $activeNow) : 0,
            'by_plan' => $byPlan,
            'by_cycle' => $byCycle,
            'movements' => MrrMovements::summarize($pairs),
            'churn_count_bp' => ChurnRate::bp($lostCount, $activeBefore),
            'churn_mrr_bp' => ChurnRate::bp($lostMrr, $mrrStart),
            'realized' => $gross,
            'fee' => $fee,
            'tax_rate_bp' => $rateBp,
            'tax_rule_id' => $rule?->id,
            'tax' => $net['tax'],
            'expenses' => $expenses['total'],
            'expenses_by_category' => $expenses['by_category'],
            'net' => $net['net'],
            'net_before_investments' => $net['net'] + ($expenses['by_category']['investment'] ?? 0),
        ];
    }

    /**
     * Saídas que caem no mês, com recorrência. Estorno (adjusts_expense_id) subtrai do mês em que é lançado.
     *
     * @return array{total: int, by_category: array<string, int>}
     */
    public function expensesIn(string $month): array
    {
        $total = 0;
        $byCategory = [];

        PlatformExpense::query()->orderBy('id')->get()->each(function (PlatformExpense $expense) use ($month, &$total, &$byCategory) {
            $date = ExpenseRecurrence::occurrenceIn(
                CarbonImmutable::instance($expense->incurred_on),
                $expense->recurrence,
                $expense->recurs_until ? CarbonImmutable::instance($expense->recurs_until) : null,
                $month,
            );

            if ($date === null) {
                return;
            }

            $sign = $expense->adjusts_expense_id !== null ? -1 : 1;
            $total += $sign * (int) $expense->amount_cents;
            $byCategory[$expense->category] = ($byCategory[$expense->category] ?? 0) + $sign * (int) $expense->amount_cents;
        });

        return ['total' => $total, 'by_category' => $byCategory];
    }

    /**
     * Histórico dos últimos meses, do mais antigo ao atual (inclusive).
     *
     * @return list<array<string, mixed>>
     */
    public function history(int $months, CarbonImmutable $today): array
    {
        $rows = [];

        for ($i = $months - 1; $i >= 0; $i--) {
            $rows[] = $this->month($today->subMonths($i)->format('Y-m'));
        }

        return $rows;
    }

    /**
     * Assinaturas em atraso dentro da tolerância (A04a: 10 dias), com dias de atraso e valor em risco.
     *
     * @return list<array{company: string, plan: string, days_late: int, mrr: int}>
     */
    public function atRisk(CarbonImmutable $now): array
    {
        $grace = (int) config('finance.grace_days', 10);
        $rows = [];

        Subscription::query()->withoutGlobalScope('company')
            ->where('source', 'manual')
            ->whereIn('status', ['active'])
            ->whereNotNull('current_period_end')
            ->where('current_period_end', '<', $now)
            ->with('company:id,name')
            ->get()
            ->each(function (Subscription $subscription) use ($now, $grace, &$rows) {
                $daysLate = (int) $subscription->current_period_end->diffInDays($now);

                if ($daysLate > $grace) {
                    return;
                }

                $rows[] = [
                    'company' => (string) $subscription->company?->name,
                    'plan' => (string) $subscription->plan,
                    'days_late' => $daysLate,
                    'mrr' => SubscriptionEvents::mrrOf($subscription, 'renewed'),
                ];
            });

        return $rows;
    }

    /**
     * Projeção de 12 meses a partir do fim do mês atual, em três cenários (RF7). Todos determinísticos.
     *
     * @return array<string, mixed>
     */
    public function projection(CarbonImmutable $today, ?int $churnBp = null, ?int $newPerMonth = null): array
    {
        $current = $this->compute($today->format('Y-m'));
        $months = (int) config('finance.projection.months', 12);
        $ticket = (int) $current['ticket'];
        $churnBp ??= (int) config('finance.projection.default_churn_bp', 200);
        $newPerMonth ??= (int) config('finance.projection.default_new_per_month', 2);

        $startMrr = (int) $current['mrr_end'];
        $rateBp = (int) $current['tax_rate_bp'];

        $contracted = array_fill(0, $months, $startMrr);
        $base = Projection::series($startMrr, $churnBp, $newPerMonth, $ticket, $months);

        $expensesByMonth = [];
        $labels = [];
        for ($i = 1; $i <= $months; $i++) {
            $label = $today->addMonths($i)->format('Y-m');
            $labels[] = $label;
            $expensesByMonth[] = $this->expensesIn($label)['total'];
        }

        $netOf = fn (array $series) => array_map(
            fn (int $gross, int $expense) => NetResult::compute($gross, 0, $rateBp, $expense)['net'],
            $series,
            $expensesByMonth,
        );

        return [
            'labels' => $labels,
            'premises' => ['churn_bp' => $churnBp, 'new_per_month' => $newPerMonth, 'ticket' => $ticket, 'start_mrr' => $startMrr, 'tax_rate_bp' => $rateBp],
            'contracted' => $contracted,
            'base' => $base,
            'net_base' => $netOf($base),
            'cash' => CashProjection::series($this->cashContracts($today), $today->format('Y-m'), $months),
        ];
    }

    /**
     * Contratos vigentes para o caixa: valor do ciclo, ciclo e próxima renovação. A próxima renovação é o fim
     * do vencimento manual quando existe; senão, o início do ciclo atual mais o ciclo. Sem churn: é o agendado.
     *
     * @return list<array{amount_cents: int, cycle: string, next_renewal: string}>
     */
    public function cashContracts(CarbonImmutable $now): array
    {
        $contracts = [];

        foreach ($this->mrrByCompanyAt($now) as $companyId => $row) {
            if ($row['mrr'] <= 0) {
                continue;
            }

            $anchor = SubscriptionEvent::query()
                ->where('company_id', $companyId)
                ->whereIn('type', ['started', 'renewed', 'upgraded'])
                ->orderByDesc('id')
                ->first();

            if ($anchor === null) {
                continue;
            }

            $subscription = Subscription::query()->withoutGlobalScope('company')->find($anchor->subscription_id);
            $cycle = (string) $anchor->cycle;
            $next = $subscription?->current_period_end?->toDateString()
                ?? CarbonImmutable::instance($anchor->occurred_at)->addMonthsNoOverflow(BillingCycle::months($cycle))->toDateString();

            $contracts[] = [
                'amount_cents' => (int) $anchor->amount_cents,
                'cycle' => $cycle,
                'next_renewal' => $next,
            ];
        }

        return $contracts;
    }
}
