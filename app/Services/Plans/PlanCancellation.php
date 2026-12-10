<?php

namespace App\Services\Plans;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Subscription;
use App\Services\Finance\SubscriptionEvents;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancelamento do plano manual pelo Admin da própria empresa: agora, ou no vencimento sem tolerância.
 * Depois do cancelamento, a empresa cai para o plano de fallback (PlanResolver). Stripe fica de fora (A04b).
 */
class PlanCancellation
{
    public function __construct(private readonly SubscriptionEvents $events) {}

    public function cancelNow(Company $company): void
    {
        DB::transaction(function () use ($company) {
            Company::query()->whereKey($company->getKey())->lockForUpdate()->firstOrFail();

            $current = $this->currentManual($company);

            $current->update(['status' => 'canceled', 'cancel_at_period_end' => false]);
            $this->events->record($current, 'canceled', 'manual');

            AuditLog::record('plan.canceled', $company, ['mode' => 'now', 'plan' => $current->plan]);
        });
    }

    public function cancelAtPeriodEnd(Company $company): void
    {
        DB::transaction(function () use ($company) {
            Company::query()->whereKey($company->getKey())->lockForUpdate()->firstOrFail();

            $current = $this->currentManual($company);

            $current->update(['cancel_at_period_end' => true]);

            AuditLog::record('plan.cancel_scheduled', $company, [
                'mode' => 'period_end',
                'plan' => $current->plan,
                'ends_on' => $current->current_period_end?->setTimezone($company->timezone())->toDateString(),
            ]);
        });
    }

    private function currentManual(Company $company): Subscription
    {
        $stripe = Subscription::ofCompany($company)
            ->where('source', 'stripe')
            ->whereIn('status', ['active', 'trialing', 'past_due'])
            ->exists();

        if ($stripe) {
            throw ValidationException::withMessages(['plan' => __('plans.stripe_managed')]);
        }

        $current = Subscription::ofCompany($company)
            ->where('source', 'manual')
            ->where('status', 'active')
            ->orderByDesc('id')
            ->first();

        if ($current === null) {
            throw ValidationException::withMessages(['plan' => __('plans.cancel.none')]);
        }

        return $current;
    }
}
