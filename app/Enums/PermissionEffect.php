<?php

namespace App\Enums;

/**
 * Ajuste individual sobre o perfil (ADR-0012). "Herdar do perfil" = não existir ajuste.
 */
enum PermissionEffect: string
{
    case Allow = 'allow';
    case Deny = 'deny';
}
