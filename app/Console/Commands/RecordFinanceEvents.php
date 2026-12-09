<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Services\Finance\SubscriptionEvents;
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
