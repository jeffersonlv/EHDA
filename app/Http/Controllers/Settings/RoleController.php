<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\RoleRequest;
use App\Models\Role;
use App\Services\AuditLogger;
use App\Services\Permissions\PermissionManager;
use App\Services\Settings\RoleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Perfis da empresa (M6b, 5.1). Toda escrita passa pelo PermissionManager (ADR-0012).
 */
class RoleController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', Role::class);

        return view('settings.roles.index', [
            'roles' => Role::query()->withCount('users')->orderByDesc('is_system_admin')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Role::class);

        return view('settings.roles.form', ['role' => new Role, 'matrix' => [], 'readOnly' => false, 'usersCount' => 0]);
    }

    public function store(RoleRequest $request, RoleService $roles): RedirectResponse
    {
        $this->authorize('create', Role::class);

        $role = $roles->create($request->user()->company, $request->validated('name'), $request->validated('description'), $request->matrix());

        return redirect()->route('settings.roles.edit', $role)->with('status', __('settings.roles.flash.created'));
    }

    public function edit(Role $role): View
    {
        $this->authorize('view', $role);

        $role->load('permissions');

        return view('settings.roles.form', [
            'role' => $role,
            'matrix' => $role->permissionMatrix(),
            'readOnly' => $role->isSystemAdmin(),
            'usersCount' => $role->users()->count(),
        ]);
    }

    public function update(RoleRequest $request, Role $role, RoleService $roles): RedirectResponse
    {
        $this->authorize('update', $role);

        $roles->update($role, $request->validated('name'), $request->validated('description'), $request->matrix());

        return redirect()->route('settings.roles.edit', $role)->with('status', __('settings.roles.flash.updated'));
    }

    public function destroy(Role $role, PermissionManager $permissions, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('delete', $role);

        $users = $role->users()->count();

        if ($users > 0) {
            $audit->log('roles.delete_blocked', $role, ['users' => $users]);

            return back()->with('error', trans_choice('settings.roles.delete_blocked', $users, ['count' => $users]));
        }

        $permissions->deleteRole($role);

        return redirect()->route('settings.roles.index')->with('status', __('settings.roles.flash.deleted'));
    }
}
