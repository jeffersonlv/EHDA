<?php

namespace App\Services\Plans;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Subscription;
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
    public function createManual(Company $company, string $plan): Subscription
    {
        if (! self::isKnown($plan)) {
            throw new \InvalidArgumentException("Plano desconhecido: {$plan}");
        }

        $subscription = new Subscription(['plan' => $plan, 'status' => 'active', 'source' => 'manual']);
        $subscription->company_id = $company->getKey();
        $subscription->save();

        return $subscription;
    }

    /**
     * Sobe o plano de uma empresa manual. Recusa descer, repetir ou mexer em empresa que assina pelo Stripe.
     */
    public function raise(Company $company, string $plan): void
    {
        if (! self::isKnown($plan)) {
            throw ValidationException::withMessages(['plan' => __('plans.unknown')]);
        }

        DB::transaction(function () use ($company, $plan) {
            // Trava a empresa: duas trocas simultâneas não podem ler o mesmo plano antigo.
            Company::query()->whereKey($company->getKey())->lockForUpdate()->firstOrFail();

            $before = $this->plans->resolve($company)['plan'];

            if ($this->hasActiveStripe($company)) {
                throw ValidationException::withMessages(['plan' => __('plans.stripe_managed')]);
            }

            if (array_search($plan, self::ORDER, true) <= array_search($before, self::ORDER, true)) {
                throw ValidationException::withMessages(['plan' => __('plans.raise_only')]);
            }

            // Mantém uma assinatura corrente só: a manual anterior é encerrada.
            Subscription::ofCompany($company)
                ->where('source', 'manual')
                ->whereIn('status', ['active', 'trialing'])
                ->update(['status' => 'canceled']);

            $this->createManual($company, $plan);

            AuditLog::record('platform.plan_changed', $company, [
                'before' => $before,
                'after' => $plan,
                'source' => 'manual',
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
