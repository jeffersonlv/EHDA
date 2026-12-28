<?php

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Concede "Ver" em Licitações abertas (PNCP) aos perfis de sistema Gestor e Operador de cada empresa (ADR-0012).
 * Perfis criados antes do módulo não têm essa linha, e a permissão ausente nega por padrão. Perfis
 * personalizados não são alterados: o Admin da empresa decide em Perfis.
 */
return new class extends Migration
{
    public function up(): void
    {
        $roleIds = DB::table('roles')
            ->whereIn('system_key', [Role::KEY_MANAGER, Role::KEY_OPERATOR])
            ->where('is_system_admin', false)
            ->pluck('id');

        foreach ($roleIds as $roleId) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'module' => Module::PublicNotices->value,
                'action' => PermissionAction::View->value,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('role_permissions')
            ->where('module', Module::PublicNotices->value)
            ->where('action', PermissionAction::View->value)
            ->delete();
    }
};
