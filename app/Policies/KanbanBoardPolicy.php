<?php

namespace App\Policies;

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Kanban (ADR-0030). Colunas, cartões e subtarefas são autorizados pelo quadro.
 * Quadro privado de que o usuário não participa responde 404, como o de outra empresa.
 */
class KanbanBoardPolicy extends CompanyScopedPolicy
{
    protected function module(): Module
    {
        return Module::Kanban;
    }

    /**
     * Dados e privacidade do quadro: quem criou ou o Admin da empresa.
     */
    public function update(User $user, Model $model): Response
    {
        $allowed = parent::update($user, $model);

        return $allowed->denied() || $model->isManagedBy($user) ? $allowed : Response::deny(__('permissions.errors.forbidden'));
    }

    public function addCards(User $user, Model $model): Response
    {
        return $this->sameCompany($user, $model) ?? $this->permission($user, PermissionAction::Create) ?? Response::allow();
    }

    /**
     * Editar e mover cartões, marcar subtarefas e organizar as colunas.
     */
    public function updateContent(User $user, Model $model): Response
    {
        return parent::update($user, $model);
    }

    protected function sameCompany(User $user, Model $model): ?Response
    {
        return parent::sameCompany($user, $model) ?? ($model->isVisibleTo($user) ? null : Response::denyAsNotFound());
    }
}
