<?php

namespace App\Enums;

/**
 * Ações por módulo (ADR-0012). Qualquer ação implica Ver no mesmo módulo.
 */
enum PermissionAction: string
{
    case View = 'view';
    case Create = 'create';
    case Update = 'update';
    case Delete = 'delete';
    case Export = 'export';

    public function label(): string
    {
        return __('permissions.actions.'.$this->value);
    }
}
