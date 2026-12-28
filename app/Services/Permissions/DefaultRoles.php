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

            // ADR-0023: licitações abertas são só leitura, também para o Operador.
            if ($module === Module::PublicNotices) {
                $operator[$module->value] = [PermissionAction::View->value];

                continue;
            }

            $operator[$module->value] = [PermissionAction::View->value, PermissionAction::Create->value, PermissionAction::Update->value];
        }

        return [Role::KEY_MANAGER => $all, Role::KEY_OPERATOR => $operator];
    }

    /**
     * Cria (ou completa, se faltar algum) os perfis padrão. Idempotente: perfis
     * existentes — mesmo renomeados ou com permissões editadas — são reconhecidos
     * pela chave estável system_key e não são alterados (QA-04). Devolve o Admin.
     */
    public function ensureFor(Company $company): Role
    {
        return DB::transaction(function () use ($company) {
            $existing = Role::withoutGlobalScope('company')
                ->where('company_id', $company->getKey())
                ->whereNotNull('system_key')
                ->get()
                ->keyBy('system_key');

            $admin = $existing->get(Role::KEY_ADMIN)
                ?? $this->create($company, Role::KEY_ADMIN, true);

            foreach (self::presets() as $key => $matrix) {
                if ($existing->has($key)) {
                    continue;
                }

                $role = $this->create($company, $key, false);

                foreach ($matrix as $module => $actions) {
                    foreach ($actions as $action) {
                        $role->permissions()->create(['module' => $module, 'action' => $action]);
                    }
                }
            }

            return $admin;
        });
    }

    /**
     * Perfil padrão da empresa pela chave estável.
     */
    public static function find(Company|int $company, string $key): ?Role
    {
        return Role::withoutGlobalScope('company')
            ->where('company_id', $company instanceof Company ? $company->getKey() : $company)
            ->where('system_key', $key)
            ->first();
    }

    private function create(Company $company, string $key, bool $systemAdmin): Role
    {
        $role = new Role([
            'name' => $this->availableName($company, __("permissions.default_roles.{$key}.name")),
            'description' => __("permissions.default_roles.{$key}.description"),
        ]);
        $role->company_id = $company->getKey();
        $role->is_system_admin = $systemAdmin;
        $role->system_key = $key;
        $role->save();

        return $role;
    }

    /**
     * Se a empresa já usa o nome padrão num perfil próprio, acrescenta um sufixo.
     */
    private function availableName(Company $company, string $name): string
    {
        $candidate = $name;
        $n = 2;

        while (Role::withoutGlobalScope('company')->where('company_id', $company->getKey())->where('name', $candidate)->exists()) {
            $candidate = "{$name} ({$n})";
            $n++;
        }

        return $candidate;
    }
}
