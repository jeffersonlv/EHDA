<?php

namespace App\Services\Addons;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\CompanyModuleActivation;
use App\Models\User;
use App\Services\Permissions\PermissionResolver;
use App\Services\Plans\PlanService;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Ponto único para os módulos liberados por empresa (ADR-0023, ADR-0027). Ativa só pelo admin da plataforma.
 * Registrado como "scoped": a situação de cada empresa é lida uma vez por requisição e descartada em set().
 * Mudar de plano não ativa nem desativa; "incluído no plano" é só preço.
 */
class ModuleActivation
{
    /** @var array<int, array<string, bool>> */
    private array $states = [];

    public function __construct(private readonly PlanService $plans) {}

    /**
     * @return array<string, array{label: string, menu_label?: string, price_monthly: ?int, included_plans: list<string>, requires: list<string>, default_on?: bool, gates_permissions?: bool}>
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

        return $this->states($company)[$module] ?? false;
    }

    /**
     * Situação de cada módulo do catálogo, em uma consulta. Sem linha no banco vale o padrão: ativo só com "default_on".
     *
     * @return array<string, bool>
     */
    public function states(Company $company): array
    {
        return $this->states[$company->getKey()] ??= $this->readStates($company);
    }

    /** @return array<string, bool> */
    private function readStates(Company $company): array
    {
        $saved = CompanyModuleActivation::query()
            ->withoutGlobalScope('company')
            ->where('company_id', $company->getKey())
            ->pluck('active', 'module');

        return collect($this->catalog())
            ->map(fn (array $definition, string $module) => (bool) ($saved[$module] ?? $definition['default_on'] ?? false))
            ->all();
    }

    /**
     * Módulos da matriz de permissões desligados para a empresa (ADR-0027). Os demais adicionais têm checagem própria.
     *
     * @return list<string>
     */
    public function blockedPermissionModules(Company $company): array
    {
        $states = $this->states($company);

        return collect($this->catalog())
            ->filter(fn (array $definition, string $module) => ($definition['gates_permissions'] ?? false) && ! $states[$module])
            ->keys()
            ->all();
    }

    /**
     * Define de uma vez a situação de todo o catálogo (criação de empresa): os listados ficam ativos, o resto não.
     *
     * @param  list<string>  $modules
     */
    public function release(Company $company, array $modules, User $by): void
    {
        DB::transaction(function () use ($company, $modules, $by) {
            // Desativa antes de ativar: um pré-requisito ligado por outro módulo não é desfeito depois.
            foreach (array_diff(array_keys($this->catalog()), $modules) as $module) {
                $this->set($company, $module, false, $by);
            }

            foreach ($modules as $module) {
                $this->set($company, $module, true, $by);
            }
        });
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
                    throw new DomainException(__('addons.blocked_by_dependents', ['modules' => $dependents->map(fn ($key) => $this->definition($key)['label'])->implode(', ')]));
                }
            }

            $row = CompanyModuleActivation::query()
                ->withoutGlobalScope('company')
                ->where('company_id', $company->getKey())
                ->where('module', $module)
                ->lockForUpdate()
                ->first();

            $previous = (bool) ($row->active ?? $this->definition($module)['default_on'] ?? false);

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

            unset($this->states[$company->getKey()]);

            if ($previous !== $active) {
                AuditLog::record('module.activation.changed', $company, [
                    'module' => $module,
                    'from' => $previous,
                    'to' => $active,
                ], $by);
            }
        });

        app(PermissionResolver::class)->forget();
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

        if ($definition['price_monthly'] === null) {
            return ['included' => $included, 'label' => __('addons.no_price'), 'price' => null];
        }

        return [
            'included' => $included,
            'label' => $included ? 'Incluído no plano' : 'Adicional de R$ '.$definition['price_monthly'].'/mês',
            'price' => $included ? null : (int) $definition['price_monthly'],
        ];
    }
}
