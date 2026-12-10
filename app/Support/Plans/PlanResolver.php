<?php

namespace App\Support\Plans;

use Carbon\CarbonImmutable;
use DateTimeZone;

/**
 * Plano efetivo de uma empresa a partir das assinaturas (A04a, regras RA1, RA2, RA3 revista, RA24/25, RA38).
 *
 * Função pura: sem banco, sem configuração, sem relógio próprio. Quem chama passa "agora" e o fuso da empresa.
 * Coberta pela fixture tests/Fixtures/plan-cases.json.
 */
final class PlanResolver
{
    /** Plano de empresas sem nenhuma assinatura (legado, §16): continuam Diamond. */
    public const LEGACY_PLAN = 'diamond';

    /** Plano quando há histórico, mas nenhuma assinatura corrente (cancelada, vencida, teste acabado). */
    public const FALLBACK_PLAN = 'silver';

    /** RA3 revista (§16 item 3): 10 dias corridos de past_due antes da suspensão. */
    public const PAST_DUE_TOLERANCE_DAYS = 10;

    /**
     * @param  list<array{plan: string, status: string, source: string, trial_ends_on?: ?string, current_period_end?: ?string, past_due_since?: ?string}>  $subscriptions
     * @return array{plan: string, suspended: bool}
     */
    public static function resolve(array $subscriptions, CarbonImmutable $now, string $timezone): array
    {
        $detail = self::resolveDetail($subscriptions, $now, $timezone);

        return ['plan' => $detail['plan'], 'suspended' => $detail['suspended']];
    }

    /**
     * Mesmo que resolve(), mais "grace": dentro do prazo de 10 dias após vencimento manual ou atraso,
     * o plano segue e a exportação CSV e o MCP ficam bloqueados (decisão do Jef).
     *
     * @return array{plan: string, suspended: bool, grace: bool}
     */
    public static function resolveDetail(array $subscriptions, CarbonImmutable $now, string $timezone): array
    {
        if ($subscriptions === []) {
            return ['plan' => self::LEGACY_PLAN, 'suspended' => false, 'grace' => false];
        }

        // Teste grátis termina no fim do dia local da empresa, não às 00:00 UTC.
        $localDay = $now->setTimezone(new DateTimeZone($timezone))->toDateString();
        $current = [];

        foreach ($subscriptions as $subscription) {
            $ok = false;
            $suspended = false;
            $grace = false;

            switch ($subscription['status']) {
                case 'trialing':
                    $ok = ! empty($subscription['trial_ends_on']) && $localDay <= $subscription['trial_ends_on'];
                    break;

                case 'active':
                    $end = $subscription['current_period_end'] ?? null;
                    $ok = empty($end) || $now->lt(CarbonImmutable::parse($end));

                    // Vencimento de plano manual: suspende e mantém o plano contratado (decisão do Jef).
                    // Cancelado pelo cliente no vencimento: acaba na data, sem a tolerância de 10 dias.
                    if (! $ok && $subscription['source'] === 'manual' && empty($subscription['cancel_at_period_end'])) {
                        $ok = true;
                        $end = CarbonImmutable::parse($end);
                        $suspended = $now->gte($end->addDays(self::PAST_DUE_TOLERANCE_DAYS));
                        $grace = ! $suspended;
                    }
                    break;

                case 'past_due':
                    $ok = true;
                    $since = $subscription['past_due_since'] ?? null;
                    // Suspensão não é rebaixamento: o plano contratado segue, só a empresa fica bloqueada.
                    $suspended = ! empty($since)
                        && $now->gte(CarbonImmutable::parse($since)->addDays(self::PAST_DUE_TOLERANCE_DAYS));
                    $grace = ! $suspended;
                    break;
            }

            if ($ok) {
                $current[] = ['subscription' => $subscription, 'suspended' => $suspended, 'grace' => $grace];
            }
        }

        if ($current === []) {
            return ['plan' => self::FALLBACK_PLAN, 'suspended' => false, 'grace' => false];
        }

        // RA38: se houver duas correntes, a que veio do Stripe prevalece sobre a manual.
        usort($current, fn (array $a, array $b) => ($a['subscription']['source'] === 'stripe' ? 0 : 1)
            <=> ($b['subscription']['source'] === 'stripe' ? 0 : 1));

        return [
            'plan' => $current[0]['subscription']['plan'],
            'suspended' => $current[0]['suspended'],
            'grace' => $current[0]['grace'],
        ];
    }
}
