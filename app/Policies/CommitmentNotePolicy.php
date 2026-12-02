<?php

namespace App\Policies;

use App\Enums\Module;

/**
 * Notas de empenho: 404 entre empresas, 403 sem a ação em "Resultado e pós-venda" (ADR-0012).
 * O acesso ao edital da URL é conferido à parte (TenderPolicy::viewPostSale).
 */
class CommitmentNotePolicy extends CompanyScopedPolicy
{
    protected function module(): Module
    {
        return Module::PostSale;
    }
}
