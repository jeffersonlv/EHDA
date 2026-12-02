<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UserPermissionsRequest;
use App\Models\User;
use App\Services\Permissions\OverrideMatrix;
use App\Services\Permissions\OverrideUpdater;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Ajustes individuais (Herdar/Permitir/Negar) por módulo e ação (M6b, 5.2). Só as diferenças são gravadas, via PermissionManager.
 */
class UserPermissionController extends Controller
{
    public function edit(User $user, OverrideMatrix $matrix): View
    {
        $this->authorize('view', $user);

        $user->load('role');
        $readOnly = $user->role->isSystemAdmin();

        return view('settings.users.permissions', [
            'target' => $user,
            'rows' => $readOnly ? [] : $matrix->rows($user),
            'readOnly' => $readOnly,
            'overridesCount' => $user->permissionOverrides()->count(),
        ]);
    }

    public function update(UserPermissionsRequest $request, User $user, OverrideUpdater $updater): RedirectResponse
    {
        $this->authorize('update', $user);

        $user->load('role');

        // O Admin do sistema ignora ajustes (ADR-0012): tela somente leitura.
        abort_if($user->role->isSystemAdmin(), 403, __('settings.permissions.admin_ignores'));

        $updater->apply($user, (array) $request->validated('overrides'));

        return redirect()->route('settings.users.permissions.edit', $user)->with('status', __('settings.permissions.flash.saved'));
    }
}
