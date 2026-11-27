<?php

namespace App\Enums;

/**
 * Situação da empresa (P4). Usuários de empresa suspensa não entram.
 */
enum CompanyStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';

    public function label(): string
    {
        return __('admin.status.'.$this->value);
    }
}
