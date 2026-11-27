<?php

namespace App\Policies;

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Perfis da empresa (ADR-0012): fora da matriz de módulos; só o perfil Admin do
 * sistema gerencia. Perfil de outra empresa → 404. O perfil Admin do sistema não
 * pode ser editado nem excluído. Telas no M6.
 */
class RolePolicy extends CompanyScopedPolicy
{
    protected function module(): Module
    {
        throw new LogicException('Perfis ficam fora da matriz de módulos.');
    }

    public function update(User $user, Model $model): Response
    {
        return $this->sameCompany($user, $model)
            ?? $this->permission($user, PermissionAction::Update)
            ?? $this->systemAdminIsReadOnly($model);
    }

    public function delete(User $user, Model $model): Response
    {
        return $this->sameCompany($user, $model)
            ?? $this->permission($user, PermissionAction::Delete)
            ?? $this->systemAdminIsReadOnly($model);
    }

    public function export(User $user): Response
    {
        return Response::denyAsNotFound();
    }

    protected function permission(User $user, PermissionAction $action): ?Response
    {
        return $user->isCompanyAdmin() ? null : Response::deny(__('permissions.errors.forbidden'));
    }

    private function systemAdminIsReadOnly(Model $role): Response
    {
        return $role instanceof Role && $role->isSystemAdmin()
            ? Response::deny(__('permissions.errors.system_admin_read_only'))
            : Response::allow();
    }
}
