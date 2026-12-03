<?php

namespace App\Policies;

use App\Enums\Module;

/**
 * Nota fiscal do empenho (A03a, plano M5 3.4): 404 entre empresas, 403 sem a ação em "Resultado e pós-venda".
 * Não exige "Margens": quem não as vê registra número, data e valor, e o tributo real fica em branco (preservado).
 */
class InvoicePolicy extends CompanyScopedPolicy
{
    protected function module(): Module
    {
        return Module::PostSale;
    }
}
