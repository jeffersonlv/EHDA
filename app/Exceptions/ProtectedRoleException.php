<?php

namespace App\Exceptions;

use DomainException;

/**
 * Regras protegidas do ADR-0012 sobre perfis: o Admin do sistema não é editável
 * nem excluível; perfil com usuários não é excluído; um Admin do sistema por empresa.
 */
class ProtectedRoleException extends DomainException
{
    public static function systemAdminIsReadOnly(): self
    {
        return new self(__('permissions.errors.system_admin_read_only'));
    }

    public static function duplicatedSystemAdmin(): self
    {
        return new self(__('permissions.errors.duplicated_system_admin'));
    }

    public static function systemKeyIsReadOnly(): self
    {
        return new self(__('permissions.errors.system_key_read_only'));
    }

    public static function inUse(): self
    {
        return new self(__('permissions.errors.role_in_use'));
    }
}
