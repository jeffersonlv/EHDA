<?php

namespace App\Policies;

use App\Enums\Module;

/**
 * Segmentos (módulo de permissão "Produtos e segmentos"): 404 entre empresas, 403 sem a ação do módulo (CompanyScopedPolicy).
 */
class SegmentPolicy extends CompanyScopedPolicy
{
    protected function module(): Module
    {
        return Module::Products;
    }
}
