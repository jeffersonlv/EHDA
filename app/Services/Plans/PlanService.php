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
        $now ??= CarbonImmutable::now('UTC');

        $rows = Subscription::ofCompany($company)
            ->orderByDesc('id')
            ->get()
            ->map(fn (Subscription $subscription) => $subscription->toResolverRow())
            ->all();

        return PlanResolver::resolve($rows, $now, $company->timezone());
    }

    public function features(Company $company, ?CarbonImmutable $now = null): PlanFeatures
    {
        return PlanFeatures::forPlan($this->resolve($company, $now)['plan'], config('plans.plans'));
    }
}
