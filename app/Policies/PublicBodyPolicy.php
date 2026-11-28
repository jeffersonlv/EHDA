<?php

namespace App\Policies;

use App\Enums\Module;

/**
 * Órgãos públicos: 404 entre empresas, 403 sem a ação do módulo (CompanyScopedPolicy).
 */
class PublicBodyPolicy extends CompanyScopedPolicy
{
    protected function module(): Module
    {
        return Module::PublicBodies;
    }
}
