<?php

namespace App\Policies;

use App\Enums\Module;

/**
 * Produtos e serviços: 404 entre empresas, 403 sem a ação do módulo (CompanyScopedPolicy).
 */
class ProductPolicy extends CompanyScopedPolicy
{
    protected function module(): Module
    {
        return Module::Products;
    }
}
