<?php

namespace App\Policies;

use App\Enums\Module;

/**
 * Editais: 404 entre empresas, 403 sem a ação do módulo (CompanyScopedPolicy). Itens,
 * documentos e esclarecimento usam view/update do edital (P6, D6).
 */
class TenderPolicy extends CompanyScopedPolicy
{
    protected function module(): Module
    {
        return Module::Tenders;
    }
}
