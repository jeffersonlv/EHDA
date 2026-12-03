<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UserPermissionsRequest;
use App\Models\Company;
use App\Models\User;
use App\Services\Permissions\OverrideMatrix;
use App\Services\Permissions\OverrideUpdater;
use App\Support\SettingsRoutes;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Ajustes individuais de um usuário da empresa pela plataforma (ADR-0016); mesmas regras do M6b.
 */
class CompanyUserPermissionController extends Controller
{
    public function edit(Company $company, User $user, OverrideMatrix $matrix): View
    {
        $user->load('role');
        $readOnly = $user->role->isSystemAdmin();

        return view('settings.users.permissions', [
            'routes' => new SettingsRoutes($company),
            'target' => $user,
            'rows' => $readOnly ? [] : $matrix->rows($user),
            'readOnly' => $readOnly,
            'overridesCount' => $user->permissionOverrides()->count(),
        ]);
    }

    public function update(UserPermissionsRequest $request, Company $company, User $user, OverrideUpdater $updater): RedirectResponse
    {
        $user->load('role');

        abort_if($user->role->isSystemAdmin(), 403, __('settings.permissions.admin_ignores'));

        $updater->apply($user, (array) $request->validated('overrides'));

        return redirect()->route('admin.companies.users.permissions.edit', [$company, $user])->with('status', __('settings.permissions.flash.saved'));
    }
}
