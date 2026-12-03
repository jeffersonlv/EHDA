<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\RoleRequest;
use App\Models\Company;
use App\Models\Role;
use App\Services\AuditLogger;
use App\Services\Permissions\PermissionManager;
use App\Services\Settings\RoleService;
use App\Support\SettingsRoutes;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Perfis de uma empresa pela plataforma (ADR-0016). Mesmos serviços do M6b; o perfil Admin do sistema
 * continua somente leitura (403 em alterar/excluir, e o PermissionManager/model também recusam).
 */
class CompanyRoleController extends Controller
{
    public function index(Company $company): View
    {
        return view('settings.roles.index', [
            'routes' => new SettingsRoutes($company),
            'roles' => Role::query()->withCount('users')->orderByDesc('is_system_admin')->orderBy('name')->get(),
        ]);
    }

    public function create(Company $company): View
    {
        return view('settings.roles.form', ['routes' => new SettingsRoutes($company), 'role' => new Role, 'matrix' => [], 'readOnly' => false, 'usersCount' => 0]);
    }

    public function store(RoleRequest $request, Company $company, RoleService $roles): RedirectResponse
    {
        $role = $roles->create($company, $request->validated('name'), $request->validated('description'), $request->matrix());

        return redirect()->route('admin.companies.roles.edit', [$company, $role])->with('status', __('settings.roles.flash.created'));
    }

    public function edit(Company $company, Role $role): View
    {
        $role->load('permissions');

        return view('settings.roles.form', [
            'routes' => new SettingsRoutes($company),
            'role' => $role,
            'matrix' => $role->permissionMatrix(),
            'readOnly' => $role->isSystemAdmin(),
            'usersCount' => $role->users()->count(),
        ]);
    }

    public function update(RoleRequest $request, Company $company, Role $role, RoleService $roles): RedirectResponse
    {
        abort_if($role->isSystemAdmin(), 403, __('permissions.errors.system_admin_read_only'));

        $roles->update($role, $request->validated('name'), $request->validated('description'), $request->matrix());

        return redirect()->route('admin.companies.roles.edit', [$company, $role])->with('status', __('settings.roles.flash.updated'));
    }

    public function destroy(Company $company, Role $role, PermissionManager $permissions, AuditLogger $audit): RedirectResponse
    {
        abort_if($role->isSystemAdmin(), 403, __('permissions.errors.system_admin_read_only'));

        $users = $role->users()->count();

        if ($users > 0) {
            $audit->log('roles.delete_blocked', $role, ['users' => $users]);

            return back()->with('error', trans_choice('settings.roles.delete_blocked', $users, ['count' => $users]));
        }

        $permissions->deleteRole($role);

        return redirect()->route('admin.companies.roles.index', $company)->with('status', __('settings.roles.flash.deleted'));
    }
}
