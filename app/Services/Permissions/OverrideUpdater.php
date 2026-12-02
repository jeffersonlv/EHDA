<?php

namespace App\Services\Permissions;

use App\Enums\Module;
use App\Enums\PermissionEffect;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Aplica só as diferenças dos ajustes individuais postados (M6b, 5.2), cada uma auditada pelo PermissionManager.
 */
class OverrideUpdater
{
    public function __construct(private readonly PermissionManager $permissions) {}

    /**
     * @param  array<string, array<string, string>>  $posted  módulo => ação => inherit|allow|deny
     */
    public function apply(User $user, array $posted): void
    {
        $user->loadMissing('permissionOverrides');
        $current = OverrideMatrix::overrideMap($user);

        DB::transaction(function () use ($user, $posted, $current) {
            foreach (Module::cases() as $module) {
                foreach ($module->actions() as $action) {
                    $desired = $posted[$module->value][$action->value] ?? null;

                    if ($desired === null) {
                        continue;
                    }

                    $effect = PermissionEffect::tryFrom($desired);

                    if (($current[$module->value][$action->value] ?? null) !== $effect) {
                        $this->permissions->setOverride($user, $module, $action, $effect);
                    }
                }
            }
        });
    }
}
