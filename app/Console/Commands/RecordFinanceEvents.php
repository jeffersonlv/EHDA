<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Services\Finance\SubscriptionEvents;
use App\Support\Finance\BillingCycle;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * A06a: registra o atraso (past_due) e a suspensão automática (RA32) de assinatura manual.
 * Idempotente: só grava quando a última linha da empresa ainda conta MRR.
 */
class RecordFinanceEvents extends Command
{
    protected $signature = 'ehda:finance-events';

    protected $description = 'Registra no histórico atrasos e suspensões automáticas de assinatura manual';

    public function handle(SubscriptionEvents $events): int
    {
        $now = CarbonImmutable::now('UTC');
        $grace = (int) config('finance.grace_days', 10);
        $recorded = 0;

        // RA24/RA26: fim do teste. O plano agendado passa a valer e começa a cobrar; sem agendado, a empresa cai para Silver.
        Subscription::query()->withoutGlobalScope('company')
            ->where('status', 'trialing')
            ->where('trial_ends_on', '<', $now->toDateString())
            ->get()
            ->each(function (Subscription $trial) use ($events, $now, &$recorded) {
                $scheduled = Subscription::query()->withoutGlobalScope('company')
                    ->where('company_id', $trial->company_id)
                    ->where('status', 'scheduled')
                    ->orderByDesc('id')
                    ->first();

                $trial->update(['status' => 'canceled']);
                $events->record($trial, 'trial_ended', 'manual', $now);
                $recorded++;

                if ($scheduled === null) {
                    return;
                }

                $cycle = (string) $scheduled->billing_cycle;
                $periodEnd = CarbonImmutable::parse($trial->trial_ends_on->toDateString().' 23:59:59', 'UTC')
                    ->addMonthsNoOverflow(BillingCycle::months($cycle));

                $scheduled->update(['status' => 'active', 'current_period_end' => $periodEnd]);
                $events->record($scheduled, 'started', 'manual', $now);
                $recorded++;
            });

        Subscription::query()->withoutGlobalScope('company')
            ->where('source', 'manual')
            ->where('status', 'active')
            ->whereNotNull('current_period_end')
            ->where('current_period_end', '<', $now)
            ->get()
            ->each(function (Subscription $subscription) use ($events, $now, $grace, &$recorded) {
                $last = SubscriptionEvent::query()
                    ->where('company_id', $subscription->company_id)
                    ->orderByDesc('id')
                    ->first();

                // Sem linha anterior com MRR, não há o que mudar: a empresa já está fora do MRR.
                if ($last === null || $last->mrr_cents === 0) {
                    return;
                }

                if ($subscription->current_period_end->lt($now->subDays($grace))) {
                    $events->record($subscription, 'suspended', 'manual', $now);
                    $recorded++;

                    return;
                }

                // Atraso dentro da tolerância: registra uma vez; o MRR não muda (RF2).
                if ($last->type !== 'past_due') {
                    $events->record($subscription, 'past_due', 'manual', $now);
                    $recorded++;
                }
            });

        $this->info("Suspensões registradas: {$recorded}.");

        return self::SUCCESS;
    }
}
