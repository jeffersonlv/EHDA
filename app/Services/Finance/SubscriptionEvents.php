<?php

namespace App\Services\Finance;

use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Support\Finance\BillingCycle;
use Carbon\CarbonImmutable;

/**
 * Grava o histórico de assinaturas (A06a, RF6). Só inclui linhas: nunca edita nem apaga evento.
 *
 * O MRR é guardado por evento: é o valor que a empresa passa a contribuir depois dele. Assim o MRR de
 * qualquer mês sai da última linha da empresa até o fim daquele mês.
 */
class SubscriptionEvents
{
    /** Tipos de evento aceitos pelo histórico. */
    public const TYPES = ['started', 'renewed', 'upgraded', 'canceled', 'past_due', 'suspended', 'reactivated', 'exempted', 'trial_started', 'trial_ended'];

    public function record(Subscription $subscription, string $type, ?string $source = null, ?CarbonImmutable $at = null, ?string $reason = null): SubscriptionEvent
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException("Evento desconhecido: {$type}");
        }

        return SubscriptionEvent::query()->create([
            'subscription_id' => $subscription->getKey(),
            'company_id' => $subscription->company_id,
            'type' => $type,
            'plan' => $subscription->plan,
            'cycle' => $subscription->billing_cycle,
            'amount_cents' => $subscription->amount_cents,
            'mrr_cents' => self::mrrOf($subscription, $type),
            'source' => $source ?? $subscription->source,
            'reason' => $reason,
            'occurred_at' => ($at ?? CarbonImmutable::now('UTC'))->utc(),
            'created_at' => CarbonImmutable::now('UTC'),
        ]);
    }

    /**
     * MRR que a assinatura contribui depois de um evento: 0 se cancelada, suspensa ou sem cobrança.
     * Atraso dentro da tolerância (past_due) continua contando no MRR (RF2).
     */
    public static function mrrOf(Subscription $subscription, string $type): int
    {
        if ($subscription->billing_mode !== 'charge' || in_array($type, ['canceled', 'suspended', 'exempted'], true)) {
            return 0;
        }

        return BillingCycle::monthlyCents((int) $subscription->amount_cents, (string) $subscription->billing_cycle);
    }
}
