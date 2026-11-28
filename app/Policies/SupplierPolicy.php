<?php

namespace App\Policies;

use App\Enums\Module;

/**
 * Fornecedores e seus contatos (contatos usam suppliers.update): 404 entre empresas, 403 sem a ação do módulo (CompanyScopedPolicy).
 */
class SupplierPolicy extends CompanyScopedPolicy
{
    protected function module(): Module
    {
        return Module::Suppliers;
    }
}
