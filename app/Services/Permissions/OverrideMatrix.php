<?php

namespace App\Services\Permissions;

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\PermissionEffect;
use App\Models\User;

/**
 * Linhas da tela de ajustes individuais (ADR-0012, D10): o ajuste de cada célula e o efeito
 * final vêm do PermissionResolver (única fonte da regra); o JS só colore o select.
 */
class OverrideMatrix
{
    public function __construct(private readonly PermissionResolver $resolver) {}

    /**
     * @return list<array{module: Module, cells: list<array{action: PermissionAction, override: string, allowed: bool, label: string}>}>
     */
    public function rows(User $user): array
    {
        $this->resolver->forget($user);
        $user->unsetRelation('permissionOverrides');
        $user->loadMissing(['role.permissions', 'permissionOverrides']);

        $overrides = self::overrideMap($user);
        $fromRole = $user->role->permissionMatrix();
        $rows = [];

        foreach (Module::cases() as $module) {
            $cells = [];
            $viewDenied = ($overrides[$module->value]['view'] ?? null) === PermissionEffect::Deny;

            foreach ($module->actions() as $action) {
                $effect = $overrides[$module->value][$action->value] ?? null;
                $allowed = $this->resolver->allows($user, $module, $action);

                $source = match (true) {
                    $effect !== null || $viewDenied => 'individual',
                    $allowed && $action->value === 'view' && ! in_array('view', $fromRole[$module->value] ?? [], true) => 'automatic',
                    default => 'role',
                };

                $cells[] = [
                    'action' => $action,
                    'override' => $effect?->value ?? 'inherit',
                    'allowed' => $allowed,
                    'label' => __($allowed ? 'settings.effective.allowed' : 'settings.effective.denied').' · '.__("settings.source.{$source}"),
                ];
            }

            $rows[] = ['module' => $module, 'cells' => $cells];
        }

        return $rows;
    }

    /**
     * @return array<string, array<string, PermissionEffect>>
     */
    public static function overrideMap(User $user): array
    {
        $map = [];

        foreach ($user->permissionOverrides as $override) {
            $map[$override->module][$override->action] = $override->effect;
        }

        return $map;
    }
}
