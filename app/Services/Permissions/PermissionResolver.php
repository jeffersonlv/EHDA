<?php

namespace App\Services\Permissions;

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\PermissionEffect;
use App\Models\User;
use App\Services\Addons\ModuleActivation;

/**
 * Permissão efetiva do usuário (ADR-0012). Registrado como "scoped": um cache por
 * requisição/job, descartado ao fim dela.
 *
 * Regras:
 * 1. Sem empresa (admin da plataforma), empresa suspensa, inativo ou sem perfil: nada.
 * 2. Perfil Admin do sistema: tudo (ignora ajustes individuais).
 * 3. Demais: para cada ação, o ajuste individual (permitir/negar) se existir;
 *    senão, a do perfil. Ação que o módulo não tem (ex.: Criar em "Margens") é sempre negada.
 * 4. "Ver" é implícito: qualquer ação efetiva no módulo liga o Ver.
 * 5. Ajuste "Negar" explícito no Ver fecha o módulo inteiro (sem Ver nada funciona,
 *    e o item some do menu).
 * 6. Módulo desligado para a empresa ("gates_permissions", ADR-0027) some para todos, inclusive o perfil Admin.
 */
class PermissionResolver
{
    /**
     * @var array<int, array<string, list<string>>>
     */
    private array $cache = [];

    public function __construct(private readonly ModuleActivation $addons) {}

    public function allows(?User $user, Module|string $module, PermissionAction|string $action = PermissionAction::View): bool
    {
        $module = $module instanceof Module ? $module : Module::tryFrom($module);
        $action = $action instanceof PermissionAction ? $action : PermissionAction::tryFrom($action);

        if ($user === null || $module === null || $action === null) {
            return false;
        }

        return in_array($action->value, $this->matrix($user)[$module->value] ?? [], true);
    }

    /**
     * Matriz efetiva: módulo => ações permitidas (com o Ver implícito já aplicado).
     *
     * @return array<string, list<string>>
     */
    public function matrix(User $user): array
    {
        if ($user->getKey() !== null && isset($this->cache[$user->getKey()])) {
            return $this->cache[$user->getKey()];
        }

        $matrix = $this->compute($user);

        if ($matrix !== []) {
            $matrix = array_diff_key($matrix, array_flip($this->addons->blockedPermissionModules($user->company)));
        }

        if ($user->getKey() !== null) {
            $this->cache[$user->getKey()] = $matrix;
        }

        return $matrix;
    }

    public function forget(?User $user = null): void
    {
        if ($user === null) {
            $this->cache = [];

            return;
        }

        unset($this->cache[$user->getKey()]);
    }

    /**
     * @return array<string, list<string>>
     */
    private function compute(User $user): array
    {
        if ($user->isPlatformAdmin() || $user->company_id === null || $user->role_id === null || ! $user->active) {
            return [];
        }

        $user->loadMissing(['company', 'role.permissions', 'permissionOverrides']);
        $role = $user->role;

        if ($user->company === null || ! $user->company->isActive()) {
            return [];
        }

        if ($role === null || (int) $role->company_id !== (int) $user->company_id) {
            return [];
        }

        if ($role->isSystemAdmin()) {
            $all = [];

            foreach (Module::cases() as $module) {
                $all[$module->value] = array_map(fn (PermissionAction $a) => $a->value, $module->actions());
            }

            return $all;
        }

        $fromRole = $role->permissionMatrix();
        $overrides = [];

        foreach ($user->permissionOverrides as $override) {
            $overrides[$override->module][$override->action] = $override->effect;
        }

        $matrix = [];

        foreach (Module::cases() as $module) {
            $moduleOverrides = $overrides[$module->value] ?? [];

            if (($moduleOverrides[PermissionAction::View->value] ?? null) === PermissionEffect::Deny) {
                continue;
            }

            $allowed = [];

            foreach ($module->actions() as $action) {
                $effect = $moduleOverrides[$action->value] ?? null;

                $granted = $effect !== null
                    ? $effect === PermissionEffect::Allow
                    : in_array($action->value, $fromRole[$module->value] ?? [], true);

                if ($granted) {
                    $allowed[] = $action->value;
                }
            }

            if ($allowed !== [] && ! in_array(PermissionAction::View->value, $allowed, true)) {
                array_unshift($allowed, PermissionAction::View->value);
            }

            if ($allowed !== []) {
                $matrix[$module->value] = $allowed;
            }
        }

        return $matrix;
    }
}
