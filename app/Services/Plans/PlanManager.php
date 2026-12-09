<?php

namespace App\Services\Plans;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Subscription;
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

    public function __construct(private readonly PlanService $plans) {}

    public static function isKnown(string $plan): bool
    {
        return in_array($plan, self::ORDER, true);
    }

    /**
     * Assinatura manual inicial, chamada pela criação da empresa.
     */
    public function createManual(Company $company, string $plan, ?CarbonImmutable $endsOn = null): Subscription
    {
        if (! self::isKnown($plan)) {
            throw new \InvalidArgumentException("Plano desconhecido: {$plan}");
        }

        // Vencimento = fim do dia escolhido no fuso da empresa. Sem data, o plano manual não vence (RA37).
        $endsAt = $endsOn === null ? null : CarbonImmutable::parse($endsOn->toDateString().' 23:59:59', $company->timezone())->utc();

        $subscription = new Subscription(['plan' => $plan, 'status' => 'active', 'source' => 'manual', 'current_period_end' => $endsAt]);
        $subscription->company_id = $company->getKey();
        $subscription->save();

        return $subscription;
    }

    /**
     * Sobe o plano de uma empresa manual. Recusa descer, repetir ou mexer em empresa que assina pelo Stripe.
     */
    public function raise(Company $company, string $plan, ?CarbonImmutable $endsOn = null): void
    {
        if (! self::isKnown($plan)) {
            throw ValidationException::withMessages(['plan' => __('plans.unknown')]);
        }

        DB::transaction(function () use ($company, $plan, $endsOn) {
            // Trava a empresa: duas trocas simultâneas não podem ler o mesmo plano antigo.
            Company::query()->whereKey($company->getKey())->lockForUpdate()->firstOrFail();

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

            // Mantém uma assinatura corrente só: a manual anterior é encerrada.
            Subscription::ofCompany($company)
                ->where('source', 'manual')
                ->whereIn('status', ['active', 'trialing'])
                ->update(['status' => 'canceled']);

            $this->createManual($company, $plan, $endsOn);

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
