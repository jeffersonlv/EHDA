<?php

namespace App\Policies\Concerns;

use App\Enums\PermissionAction;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Recursos de Configurações (perfis, usuários, permissões): fora da matriz de módulos,
 * só o perfil Admin do sistema gerencia (ADR-0012). Empresa (404) continua antes (403).
 */
trait ManagedByCompanyAdmin
{
    public function export(User $user): Response
    {
        return Response::denyAsNotFound();
    }

    protected function permission(User $user, PermissionAction $action): ?Response
    {
        return $user->isCompanyAdmin() && $user->canSignIn() ? null : Response::deny(__('permissions.errors.forbidden'));
    }
}
