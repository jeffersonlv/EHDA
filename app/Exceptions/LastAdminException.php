<?php

namespace App\Exceptions;

use DomainException;

/**
 * A empresa precisa ter sempre ao menos um usuário Admin ativo (ADR-0012):
 * o último não pode ser removido, desativado ou rebaixado.
 */
class LastAdminException extends DomainException
{
    public static function make(): self
    {
        return new self(__('permissions.errors.last_admin'));
    }
}
