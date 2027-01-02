<?php

namespace App\Policies;

use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Chamados de suporte (ADR-0028): todo usuário da empresa abre e acompanha os seus; o Admin da empresa acompanha
 * todos. Não há módulo de permissão: pedir ajuda não depende do perfil. Outra empresa → 404; colega → 403.
 */
class SupportTicketPolicy
{
    public function viewAny(User $user): Response
    {
        return $user->company_id === null ? Response::denyAsNotFound() : Response::allow();
    }

    public function create(User $user): Response
    {
        return $this->viewAny($user);
    }

    public function view(User $user, SupportTicket $ticket): Response
    {
        if (! $user->belongsToCompanyId($ticket->company_id)) {
            return Response::denyAsNotFound();
        }

        return $user->isCompanyAdmin() || $ticket->user_id === $user->getKey()
            ? Response::allow()
            : Response::deny(__('permissions.errors.forbidden'));
    }

    /** Responder e encerrar. */
    public function update(User $user, SupportTicket $ticket): Response
    {
        return $this->view($user, $ticket);
    }
}
