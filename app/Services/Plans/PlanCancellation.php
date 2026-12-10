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

    /**
     * Encerramento pelo admin da plataforma: na hora, com motivo obrigatório. Registra o evento no histórico
     * da empresa (origem "platform") e na auditoria. Empresa que assina pelo Stripe é recusada (RA38).
     */
    public function cancelByPlatform(Company $company, string $reason): void
    {
        DB::transaction(function () use ($company, $reason) {
            Company::query()->whereKey($company->getKey())->lockForUpdate()->firstOrFail();

            $current = $this->currentManual($company);

            $current->update(['status' => 'canceled', 'cancel_at_period_end' => false]);
            $this->events->record($current, 'canceled', 'platform', null, $reason);

            AuditLog::record('platform.plan_canceled', $company, ['plan' => $current->plan, 'reason' => $reason]);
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

    /**
     * Desfaz o cancelamento marcado para o vencimento. Só vale enquanto o plano ainda não venceu.
     */
    public function undoPeriodEnd(Company $company): void
    {
        DB::transaction(function () use ($company) {
            Company::query()->whereKey($company->getKey())->lockForUpdate()->firstOrFail();

            $current = $this->currentManual($company);

            if (! $current->cancel_at_period_end) {
                throw ValidationException::withMessages(['plan' => __('plans.cancel.not_scheduled')]);
            }

            if ($current->current_period_end !== null && $current->current_period_end->isPast()) {
                throw ValidationException::withMessages(['plan' => __('plans.cancel.undo_expired')]);
            }

            $current->update(['cancel_at_period_end' => false]);

            AuditLog::record('plan.cancel_undone', $company, ['mode' => 'period_end', 'plan' => $current->plan]);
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
