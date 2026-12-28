<?php

namespace App\Services\Addons;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\CompanyModuleActivation;
use App\Models\User;
use App\Services\Plans\PlanService;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Ponto único para módulos adicionais por empresa (ADR-0024). Ativa só pelo admin da plataforma.
 * Mudar de plano não ativa nem desativa; "incluído no plano" é só preço.
 */
class ModuleActivation
{
    public function __construct(private readonly PlanService $plans) {}

    /**
     * @return array<string, array{label: string, price_monthly: int, included_plans: list<string>, requires: list<string>}>
     */
    public function catalog(): array
    {
        return (array) config('addons.modules', []);
    }

    public function definition(string $module): array
    {
        return $this->catalog()[$module] ?? throw new InvalidArgumentException("Módulo adicional desconhecido: {$module}");
    }

    public function isActive(?Company $company, string $module): bool
    {
        if ($company === null) {
            return false;
        }

        return CompanyModuleActivation::query()
            ->withoutGlobalScope('company')
            ->where('company_id', $company->getKey())
            ->where('module', $module)
            ->where('active', true)
            ->exists();
    }

    /**
     * Ativa ou desativa para a empresa, com trilha em audit_logs. Ativar liga os pré-requisitos antes;
     * desativar é recusado se algum módulo que depende dele estiver ativo.
     */
    public function set(Company $company, string $module, bool $active, User $by): void
    {
        $this->definition($module);

        DB::transaction(function () use ($company, $module, $active, $by) {
            if ($active) {
                foreach ($this->definition($module)['requires'] as $required) {
                    if (! $this->isActive($company, $required)) {
                        $this->set($company, $required, true, $by);
                    }
                }
            } else {
                $dependents = collect($this->catalog())
                    ->filter(fn ($def, $key) => in_array($module, $def['requires'], true) && $this->isActive($company, $key))
                    ->keys();

                if ($dependents->isNotEmpty()) {
                    throw new DomainException(__('public_notices.admin.blocked_by_dependents', ['modules' => $dependents->implode(', ')]));
                }
            }

            $row = CompanyModuleActivation::query()
                ->withoutGlobalScope('company')
                ->where('company_id', $company->getKey())
                ->where('module', $module)
                ->lockForUpdate()
                ->first();

            $previous = (bool) $row?->active;

            if ($row === null) {
                $row = new CompanyModuleActivation;
                $row->company_id = $company->getKey();
                $row->module = $module;
            }

            $row->forceFill([
                'active' => $active,
                'changed_at' => now(),
                'changed_by' => $by->getKey(),
            ])->save();

            if ($previous !== $active) {
                AuditLog::record('module.activation.changed', $company, [
                    'module' => $module,
                    'from' => $previous,
                    'to' => $active,
                ], $by);
            }
        });
    }

    /**
     * Texto de cobrança para a aba Plano. A cobrança é manual: aqui só se informa o preço.
     *
     * @return array{included: bool, label: string, price: ?int}
     */
    public function pricing(Company $company, string $module): array
    {
        $definition = $this->definition($module);
        $plan = $this->plans->resolve($company)['plan'] ?? null;
        $included = in_array($plan, $definition['included_plans'], true);

        return [
            'included' => $included,
            'label' => $included ? 'Incluído no plano' : 'Adicional de R$ '.$definition['price_monthly'].'/mês',
            'price' => $included ? null : (int) $definition['price_monthly'],
        ];
    }
}
