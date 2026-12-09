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
        return PlanFeatures::forPlan($this->resolve($company, $now)['plan'], config('plans.plans'));
    }
}
