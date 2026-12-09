<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Services\Finance\SubscriptionEvents;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * A06a: registra a suspensão automática de assinatura manual depois da tolerância de 10 dias (RA32).
 * Idempotente: só grava quando a última linha da empresa ainda conta MRR.
 */
class RecordFinanceEvents extends Command
{
    protected $signature = 'ehda:finance-events';

    protected $description = 'Registra no histórico as suspensões automáticas de assinatura manual';

    public function handle(SubscriptionEvents $events): int
    {
        $now = CarbonImmutable::now('UTC');
        $grace = (int) config('finance.grace_days', 10);
        $recorded = 0;

        Subscription::query()->withoutGlobalScope('company')
            ->where('source', 'manual')
            ->where('status', 'active')
            ->whereNotNull('current_period_end')
            ->where('current_period_end', '<', $now->subDays($grace))
            ->get()
            ->each(function (Subscription $subscription) use ($events, $now, &$recorded) {
                $last = SubscriptionEvent::query()
                    ->where('company_id', $subscription->company_id)
                    ->orderByDesc('id')
                    ->first();

                if ($last === null || $last->mrr_cents === 0) {
                    return;
                }

                $events->record($subscription, 'suspended', 'manual', $now);
                $recorded++;
            });

        $this->info("Suspensões registradas: {$recorded}.");

        return self::SUCCESS;
    }
}
