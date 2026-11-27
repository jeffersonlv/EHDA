<?php

namespace App\Services\Permissions;

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Models\Company;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

/**
 * Perfis padrão de toda empresa nova (ADR-0012): Admin (do sistema), Gestor e Operador.
 * Gestor e Operador são editáveis pela empresa (telas no M6); estes são só os valores iniciais.
 */
class DefaultRoles
{
    /**
     * Matriz inicial de Gestor e Operador.
     *
     * @return array<string, array<string, list<string>>>
     */
    public static function presets(): array
    {
        $all = [];

        foreach (Module::cases() as $module) {
            $all[$module->value] = array_map(fn (PermissionAction $a) => $a->value, $module->actions());
        }

        $operator = [];

        foreach (Module::cases() as $module) {
            if ($module === Module::Financials) {
                continue;
            }

            $operator[$module->value] = [PermissionAction::View->value, PermissionAction::Create->value, PermissionAction::Update->value];
        }

        return ['manager' => $all, 'operator' => $operator];
    }

    /**
     * Cria (ou completa, se já existirem) os perfis padrão. Idempotente: perfis
     * existentes não são alterados. Devolve o perfil Admin do sistema.
     */
    public function ensureFor(Company $company): Role
    {
        return DB::transaction(function () use ($company) {
            $roles = Role::withoutGlobalScope('company')->where('company_id', $company->getKey());

            $admin = (clone $roles)->where('is_system_admin', true)->first()
                ?? $this->create($company, __('permissions.default_roles.admin.name'), __('permissions.default_roles.admin.description'), true);

            $presets = self::presets();

            foreach (['manager', 'operator'] as $key) {
                $name = __("permissions.default_roles.{$key}.name");

                if ((clone $roles)->where('name', $name)->exists()) {
                    continue;
                }

                $role = $this->create($company, $name, __("permissions.default_roles.{$key}.description"), false);

                foreach ($presets[$key] as $module => $actions) {
                    foreach ($actions as $action) {
                        $role->permissions()->create(['module' => $module, 'action' => $action]);
                    }
                }
            }

            return $admin;
        });
    }

    private function create(Company $company, string $name, string $description, bool $systemAdmin): Role
    {
        $role = new Role(['name' => $name, 'description' => $description]);
        $role->company_id = $company->getKey();
        $role->is_system_admin = $systemAdmin;
        $role->save();

        return $role;
    }
}
