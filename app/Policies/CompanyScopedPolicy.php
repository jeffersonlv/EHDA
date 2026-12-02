<?php

namespace App\Policies;

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Models\User;
use App\Services\Permissions\PermissionResolver;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Base de toda policy de recurso de empresa (ADR-0003 + ADR-0012).
 *
 * Ordem fixa: empresa antes de permissão.
 * 1. Recurso de outra empresa → 404 (Response::denyAsNotFound), nunca 403.
 * 2. Recurso da própria empresa sem a permissão do módulo → 403.
 *
 * Cada policy concreta informa o módulo da matriz em module(). Não há Gate::before:
 * o admin da plataforma não é "superusuário" de dados de empresa (D4).
 */
abstract class CompanyScopedPolicy
{
    abstract protected function module(): Module;

    public function viewAny(User $user): Response
    {
        return $this->companyUser($user) ?? $this->permission($user, PermissionAction::View) ?? Response::allow();
    }

    public function view(User $user, Model $model): Response
    {
        return $this->sameCompany($user, $model) ?? $this->permission($user, PermissionAction::View) ?? Response::allow();
    }

    public function create(User $user): Response
    {
        return $this->companyUser($user) ?? $this->permission($user, PermissionAction::Create) ?? Response::allow();
    }

    public function update(User $user, Model $model): Response
    {
        return $this->sameCompany($user, $model) ?? $this->permission($user, PermissionAction::Update) ?? Response::allow();
    }

    public function delete(User $user, Model $model): Response
    {
        return $this->sameCompany($user, $model) ?? $this->permission($user, PermissionAction::Delete) ?? Response::allow();
    }

    public function export(User $user): Response
    {
        return $this->companyUser($user) ?? $this->permission($user, PermissionAction::Export) ?? Response::allow();
    }

    /**
     * Usuário sem empresa (admin da plataforma) não usa recursos de empresa: 404.
     */
    protected function companyUser(User $user): ?Response
    {
        return $user->company_id === null ? Response::denyAsNotFound() : null;
    }

    /**
     * null = mesma empresa; senão 404 (não revela que o recurso existe).
     */
    protected function sameCompany(User $user, Model $model): ?Response
    {
        return $user->belongsToCompanyId($model->getAttribute('company_id')) ? null : Response::denyAsNotFound();
    }

    /**
     * null = permitido pela permissão efetiva; senão 403.
     */
    protected function permission(User $user, PermissionAction $action): ?Response
    {
        return app(PermissionResolver::class)->allows($user, $this->module(), $action)
            ? null
            : Response::deny(__('permissions.errors.forbidden'));
    }

    /**
     * Como permission(), mas para um segundo módulo (ex.: Resultado e pós-venda dentro do edital).
     */
    protected function permissionIn(User $user, Module $module, PermissionAction $action): ?Response
    {
        return app(PermissionResolver::class)->allows($user, $module, $action)
            ? null
            : Response::deny(__('permissions.errors.forbidden'));
    }
}
