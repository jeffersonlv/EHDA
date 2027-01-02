<?php

namespace App\Support;

use App\Enums\Module;
use App\Models\User;
use App\Services\Addons\ModuleActivation;
use App\Services\Permissions\PermissionResolver;
use App\Services\Plans\PlanService;
use App\Services\Support\Impersonation;
use Illuminate\Support\Facades\Route;

/**
 * Itens de menu visíveis para o usuário (config/ehda.php → navigation).
 *
 * Um item aparece só se a rota existir (cada módulo "acende" o seu, D9) e se o
 * usuário puder: "Ver" no módulo (ADR-0012) ou, para Configurações, perfil Admin.
 * Isto é só apresentação: as rotas têm a própria checagem no servidor.
 */
class Navigation
{
    public function __construct(
        private readonly PermissionResolver $permissions,
        private readonly NavigationBadges $badges,
        private readonly ModuleActivation $addons,
    ) {}

    /**
     * @return list<array{route: string, url: string, label: string, short: string, icon: string, bottom: bool, active: bool, badge: ?int, separated: bool}>
     */
    public function items(User $user, string $area = 'company'): array
    {
        $config = $area === 'admin' ? config('ehda.admin_navigation', []) : config('ehda.navigation', []);
        $items = [];

        foreach ($config as $item) {
            if (! Route::has($item['route']) || ! $this->visible($user, $item)) {
                continue;
            }

            $label = __($item['label']);

            $items[] = [
                'route' => $item['route'],
                'url' => route($item['route']),
                'label' => $label,
                'short' => isset($item['short']) ? __($item['short']) : $label,
                'icon' => $item['icon'],
                'bottom' => (bool) ($item['bottom'] ?? false),
                'active' => request()->routeIs($this->pattern($item['route'])),
                'badge' => isset($item['badge']) ? $this->badges->resolve($item['badge'], $user) : null,
                'separated' => (bool) ($item['separated'] ?? false),
            ];
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function visible(User $user, array $item): bool
    {
        if (($item['hidden_in_support'] ?? false) && Impersonation::state() !== null) {
            return false;
        }

        if ($item['admin_only'] ?? false) {
            // Configurações ficam bloqueadas durante o acesso de suporte (ADR-0016).
            if (Impersonation::state() !== null) {
                return false;
            }

            return $user->isCompanyAdmin();
        }

        // Módulo adicional (ADR-0024): precisa estar ativado para a empresa, além da permissão "Ver".
        if (isset($item['addon']) && ! $this->addons->isActive($user->company, $item['addon'])) {
            return false;
        }

        $module = $item['module'] ?? null;

        if ($module === null) {
            return true;
        }

        return $this->permissions->allows($user, $module instanceof Module ? $module : Module::from($module));
    }

    /**
     * Itens bloqueados (vitrine, RA22): aparecem sem link para quem não tem o recurso no plano.
     *
     * @return list<array{label: string, hint: string}>
     */
    public function locked(User $user): array
    {
        $company = $user->company;
        $locked = [];

        if ($company !== null && ! app(PlanService::class)->aiEnabled($company)) {
            $locked[] = ['label' => __('plans.nav.connect_ia'), 'hint' => __('plans.nav.connect_ia_hint')];
        }

        // ADR-0023 (D5) e ADR-0027: módulo desativado aparece bloqueado, sem link, com texto de como contratar.
        foreach ($company === null ? [] : array_keys($this->addons->states($company), false, true) as $module) {
            $definition = $this->addons->definition($module);
            $locked[] = ['label' => $definition['menu_label'] ?? $definition['label'], 'hint' => __('addons.descriptions.'.$module).' '.__('addons.locked_hint')];
        }

        return $locked;
    }

    /**
     * "tenders.index" fica ativo em qualquer rota "tenders.*".
     */
    private function pattern(string $route): string
    {
        return str_ends_with($route, '.index') ? substr($route, 0, -6).'.*' : $route;
    }
}
