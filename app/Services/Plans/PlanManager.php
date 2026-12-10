<?php

namespace App\Services\Plans;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\PlanPrice;
use App\Models\Subscription;
use App\Services\Finance\SubscriptionEvents;
use App\Support\Finance\BillingCycle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Troca de plano pela plataforma, sem cobrança (A04a, RA35–RA39).
 *
 * - Criação: o plano é obrigatório e a assinatura nasce manual, ativa e sem fim.
 * - Depois de criada, o plano só sobe (RA36). Descer, ou repetir o mesmo plano, é recusado (RA36, RA39).
 * - Empresa que assina pelo Stripe segue o Stripe: a troca manual é recusada (RA38).
 * - Toda troca é auditada com origem e valores de antes e depois (RA6).
 */
class PlanManager
{
    /** Ordem crescente de capacidade. */
    public const ORDER = ['silver', 'gold', 'diamond', 'ia'];

    public function __construct(private readonly PlanService $plans, private readonly SubscriptionEvents $events) {}

    /**
     * Valor de lista do plano no ciclo (config/finance.php), em centavos. Plano sem preço ou ciclo inválido → 0.
     */
    public static function listPriceCents(string $plan, string $cycle): int
    {
        $stored = PlanPrice::query()->where(['plan' => $plan, 'cycle' => $cycle])->value('amount_cents');

        return $stored !== null ? (int) $stored : (int) config("finance.prices.{$plan}.{$cycle}", 0);
    }

    public static function isKnown(string $plan): bool
    {
        return in_array($plan, self::ORDER, true);
    }

    /**
     * Assinatura manual inicial, chamada pela criação da empresa.
     */
    public function createManual(Company $company, string $plan, ?CarbonImmutable $endsOn = null, array $billing = [], string $eventType = 'started'): Subscription
    {
        if (! self::isKnown($plan)) {
            throw new \InvalidArgumentException("Plano desconhecido: {$plan}");
        }

        $billing = self::billingDefaults($plan, $billing);

        // Vencimento = fim do dia escolhido no fuso da empresa. Sem data, o plano manual não vence (RA37).
        $endsAt = $endsOn === null ? null : CarbonImmutable::parse($endsOn->toDateString().' 23:59:59', $company->timezone())->utc();

        $subscription = new Subscription(['plan' => $plan, 'status' => 'active', 'source' => 'manual', 'current_period_end' => $endsAt] + $billing);
        $subscription->company_id = $company->getKey();
        $subscription->save();

        $this->events->record($subscription, $eventType, 'manual');

        return $subscription;
    }

    /**
     * RA24: teste grátis de 1 mês no Diamond, sem cartão, criado junto com a empresa. Um por CNPJ, porque o CNPJ
     * é único e empresa não é excluída. Termina no fim do dia local da empresa.
     */
    public function startTrial(Company $company, ?CarbonImmutable $now = null): Subscription
    {
        $now ??= CarbonImmutable::now('UTC');
        $endsOn = $now->setTimezone($company->timezone())->addMonthNoOverflow()->toDateString();

        $subscription = new Subscription([
            'plan' => 'diamond',
            'status' => 'trialing',
            'source' => 'manual',
            'trial_ends_on' => $endsOn,
        ] + self::billingDefaults('diamond', ['billing_mode' => 'exempt', 'exempt_reason' => 'Teste grátis']));
        $subscription->company_id = $company->getKey();
        $subscription->save();

        $this->events->record($subscription, 'trial_started', 'manual', $now);

        return $subscription;
    }

    /**
     * Plano que começa a cobrar no fim do teste (RA35 na criação). Fica como linha "scheduled", que o resolvedor
     * ignora até o teste acabar. Trocar de novo substitui o agendado anterior.
     */
    public function scheduleAfterTrial(Company $company, string $plan, array $billing = []): Subscription
    {
        if (! self::isKnown($plan)) {
            throw new \InvalidArgumentException("Plano desconhecido: {$plan}");
        }

        Subscription::ofCompany($company)->where('status', 'scheduled')->update(['status' => 'canceled']);

        $subscription = new Subscription(['plan' => $plan, 'status' => 'scheduled', 'source' => 'manual'] + self::billingDefaults($plan, $billing));
        $subscription->company_id = $company->getKey();
        $subscription->save();

        return $subscription;
    }

    /**
     * Valores de cobrança: o que o admin informou, senão o valor de lista do plano no ciclo (mensal por padrão).
     *
     * @return array{amount_cents: int, billing_cycle: string, billing_mode: string, exempt_reason: ?string, currency: string}
     */
    public static function billingDefaults(string $plan, array $billing): array
    {
        $cycle = $billing['billing_cycle'] ?? 'monthly';
        $mode = $billing['billing_mode'] ?? 'charge';

        return [
            'amount_cents' => $mode === 'exempt' ? 0 : (int) ($billing['amount_cents'] ?? self::listPriceCents($plan, $cycle)),
            'billing_cycle' => BillingCycle::months($cycle) > 0 ? $cycle : 'monthly',
            'billing_mode' => $mode,
            'exempt_reason' => $mode === 'exempt' ? ($billing['exempt_reason'] ?? 'Sem cobrança') : null,
            'currency' => 'BRL',
        ];
    }

    /**
     * Sobe o plano de uma empresa manual. Recusa descer, repetir ou mexer em empresa que assina pelo Stripe.
     */
    public function raise(Company $company, string $plan, ?CarbonImmutable $endsOn = null, array $billing = []): void
    {
        if (! self::isKnown($plan)) {
            throw ValidationException::withMessages(['plan' => __('plans.unknown')]);
        }

        DB::transaction(function () use ($company, $plan, $endsOn, &$billing) {
            // Trava a empresa: duas trocas simultâneas não podem ler o mesmo plano antigo.
            Company::query()->whereKey($company->getKey())->lockForUpdate()->firstOrFail();

            // Durante o teste, a troca define o plano que começa a cobrar no fim dele (RA24, RA26).
            $trial = Subscription::ofCompany($company)->where('status', 'trialing')->orderByDesc('id')->first();

            if ($trial !== null) {
                $this->scheduleAfterTrial($company, $plan, $billing);

                // Data de vencimento informada durante o teste encerra o teste nesse dia (o plano agendado começa depois).
                if ($endsOn !== null) {
                    $trial->update(['trial_ends_on' => $endsOn->toDateString()]);
                }

                AuditLog::record('platform.plan_scheduled', $company, [
                    'plan' => $plan,
                    'billing_cycle' => $billing['billing_cycle'] ?? null,
                    'trial_ends_on' => $endsOn?->toDateString(),
                ]);

                return;
            }

            $before = $this->plans->resolve($company)['plan'];

            if ($this->hasActiveStripe($company)) {
                throw ValidationException::withMessages(['plan' => __('plans.stripe_managed')]);
            }

            $rank = array_search($plan, self::ORDER, true) <=> array_search($before, self::ORDER, true);

            if ($rank < 0) {
                throw ValidationException::withMessages(['plan' => __('plans.raise_only')]);
            }

            // Mesmo plano só como renovação: exige uma assinatura manual anterior e a nova data de vencimento.
            if ($rank === 0 && ($endsOn === null || ! Subscription::ofCompany($company)->where('source', 'manual')->exists())) {
                throw ValidationException::withMessages(['plan' => __('plans.same_plan')]);
            }

            // Valores que o admin não informou herdam da assinatura anterior (troca de plano mantém o ciclo).
            $previous = Subscription::ofCompany($company)->where('source', 'manual')->whereIn('status', ['active', 'trialing'])->orderByDesc('id')->first();
            $billing = $previous === null ? $billing : $billing + array_intersect_key($previous->getAttributes(), array_flip(['billing_cycle', 'billing_mode', 'exempt_reason']));

            // Mantém uma assinatura corrente só: a manual anterior é encerrada, e o histórico registra o cancelamento
            // antes do novo começo (o último evento da empresa é o que vale para o MRR).
            Subscription::ofCompany($company)
                ->where('source', 'manual')
                ->whereIn('status', ['active', 'trialing'])
                ->get()
                ->each(function (Subscription $old) {
                    $old->update(['status' => 'canceled']);
                    $this->events->record($old, 'canceled', 'manual');
                });

            $this->createManual($company, $plan, $endsOn, $billing, $rank > 0 ? 'upgraded' : 'renewed');

            AuditLog::record('platform.plan_changed', $company, [
                'before' => $before,
                'after' => $plan,
                'source' => 'manual',
                'ends_on' => $endsOn?->toDateString(),
            ]);
        });
    }

    private function hasActiveStripe(Company $company): bool
    {
        return Subscription::ofCompany($company)
            ->where('source', 'stripe')
            ->whereIn('status', ['active', 'trialing', 'past_due'])
            ->exists();
    }
}
