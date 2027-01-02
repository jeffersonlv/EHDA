<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Concede o Kanban (ADR-0030) aos perfis Gestor e Operador que já existem, com os mesmos valores iniciais das
 * empresas novas (DefaultRoles). Perfis próprios não mudam: o Admin da empresa decide em Perfis.
 */
return new class extends Migration
{
    private const GRANTS = [
        Role::KEY_MANAGER => ['view', 'create', 'update', 'delete'],
        Role::KEY_OPERATOR => ['view', 'create', 'update'],
    ];

    public function up(): void
    {
        foreach (self::GRANTS as $key => $actions) {
            $roleIds = DB::table('roles')->where('system_key', $key)->where('is_system_admin', false)->pluck('id');

            foreach ($roleIds as $roleId) {
                DB::table('role_permissions')->insertOrIgnore(array_map(
                    fn (string $action) => ['role_id' => $roleId, 'module' => 'kanban', 'action' => $action],
                    $actions,
                ));
            }
        }
    }

    public function down(): void
    {
        DB::table('role_permissions')->where('module', 'kanban')->delete();
        DB::table('user_permission_overrides')->where('module', 'kanban')->delete();
    }
};
