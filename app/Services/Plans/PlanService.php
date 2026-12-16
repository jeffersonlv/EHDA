<?php

namespace App\Services\Plans;

use App\Models\Company;
use App\Models\Subscription;
use App\Support\Plans\PlanFeatures;
use App\Support\Plans\PlanResolver;
use Carbon\CarbonImmutable;

/**
 * Plano efetivo de uma empresa, lido do banco e passado ao resolvedor puro (A04a).
 */
class PlanService
{
    /** @return array{plan: string, suspended: bool} */
    public function resolve(Company $company, ?CarbonImmutable $now = null): array
    {
        $detail = $this->detail($company, $now);

        return ['plan' => $detail['plan'], 'suspended' => $detail['suspended']];
    }

    /**
     * Exportação CSV e MCP ficam bloqueados durante o prazo de 10 dias (vencimento manual ou atraso). RA32.
     */
    public function exportsBlocked(Company $company, ?CarbonImmutable $now = null): bool
    {
        return $this->detail($company, $now)['grace'];
    }

    /**
     * Data de vencimento do plano corrente, no dia local da empresa: fim do teste ou fim do período.
     * Null quando a assinatura não tem prazo (ex.: plano legado sem assinatura).
     */
    public function expiresOn(Company $company): ?CarbonImmutable
    {
        $subscription = Subscription::ofCompany($company)
            ->whereIn('status', ['trialing', 'active', 'past_due'])
            ->orderByDesc('id')
            ->first();

        if ($subscription === null) {
            return null;
        }

        $timezone = $company->timezone();

        if ($subscription->status === 'trialing') {
            return $subscription->trial_ends_on === null ? null : CarbonImmutable::parse($subscription->trial_ends_on->format('Y-m-d'), $timezone)->startOfDay();
        }

        return $subscription->current_period_end === null ? null : CarbonImmutable::parse($subscription->current_period_end->setTimezone($timezone)->format('Y-m-d'), $timezone)->startOfDay();
    }

    /** @return array{plan: string, suspended: bool, grace: bool} */
    private function detail(Company $company, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('UTC');

        $rows = Subscription::ofCompany($company)
            ->orderByDesc('id')
            ->get()
            ->map(fn (Subscription $subscription) => $subscription->toResolverRow())
            ->all();

        return PlanResolver::resolveDetail($rows, $now, $company->timezone());
    }

    public function features(Company $company, ?CarbonImmutable $now = null): PlanFeatures
    {
        return PlanFeatures::forPlan($this->resolve($company, $now)['plan'], app(PlanCatalog::class)->plans());
    }

    /**
     * Se a empresa tem o plano de IA (MCP). Lido uma vez por requisição: a navegação e a ajuda
     * da página usam o mesmo valor, sem consultar a assinatura de novo.
     */
    public function aiEnabled(Company $company): bool
    {
        $key = 'ehda.ai_plan.'.$company->getKey();
        $attributes = request()->attributes;

        if (! $attributes->has($key)) {
            $attributes->set($key, $this->features($company)->mcp());
        }

        return (bool) $attributes->get($key);
    }
}
