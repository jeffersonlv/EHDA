<?php

namespace App\Services\PublicNotices;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\CompanyPublicNoticeActivation;
use App\Models\User;
use App\Services\Plans\PlanService;
use Illuminate\Support\Facades\DB;

/**
 * Ponto único que responde se a empresa tem o módulo "Licitações abertas" (ADR-0023, D1–D4).
 * Mudar de plano não ativa nem desativa. "Incluído no plano" não significa ativado.
 */
class PublicNoticeActivation
{
    public function __construct(private readonly PlanService $plans) {}

    public function isActiveFor(?Company $company): bool
    {
        if ($company === null) {
            return false;
        }

        return CompanyPublicNoticeActivation::query()
            ->withoutGlobalScope('company')
            ->where('company_id', $company->getKey())
            ->where('active', true)
            ->exists();
    }

    /**
     * Ativa ou desativa para a empresa, com trilha em audit_logs (quem, quando e de/para).
     */
    public function set(Company $company, bool $active, User $by): void
    {
        DB::transaction(function () use ($company, $active, $by) {
            $row = CompanyPublicNoticeActivation::query()
                ->withoutGlobalScope('company')
                ->where('company_id', $company->getKey())
                ->lockForUpdate()
                ->first();

            $previous = (bool) $row?->active;

            if ($row === null) {
                $row = new CompanyPublicNoticeActivation;
                $row->company_id = $company->getKey();
            }

            $row->forceFill([
                'active' => $active,
                'changed_at' => now(),
                'changed_by' => $by->getKey(),
            ])->save();

            if ($previous !== $active) {
                AuditLog::record('public_notices.activation.changed', $company, [
                    'from' => $previous,
                    'to' => $active,
                ], $by);
            }
        });
    }

    /**
     * Texto da cobrança para a aba Plano. A cobrança é manual (D4): aqui só se informa o preço.
     *
     * @return array{included: bool, label: string, price: ?string}
     */
    public function pricing(Company $company): array
    {
        $plan = $this->plans->resolve($company)['plan'] ?? null;
        $included = in_array($plan, (array) config('pncp.included_plans'), true);

        return [
            'included' => $included,
            'label' => $included ? 'Incluído no plano' : 'Adicional de R$ '.config('pncp.addon_price_monthly').'/mês',
            'price' => $included ? null : (string) config('pncp.addon_price_monthly'),
        ];
    }
}
