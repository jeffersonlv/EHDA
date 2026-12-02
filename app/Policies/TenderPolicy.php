<?php

namespace App\Policies;

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Models\Tender;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Editais: 404 entre empresas, 403 sem a ação do módulo (CompanyScopedPolicy). Itens,
 * documentos e esclarecimento usam view/update do edital (P6, D6).
 *
 * M5 (3.4): resultado e pós-venda cruzam dois módulos. Ver = Ver em Editais + Ver em "Resultado e
 * pós-venda"; informar resultado = Ver em Editais + Editar em "Resultado e pós-venda".
 */
class TenderPolicy extends CompanyScopedPolicy
{
    protected function module(): Module
    {
        return Module::Tenders;
    }

    public function viewResult(User $user, Tender $tender): Response
    {
        return $this->sameCompany($user, $tender)
            ?? $this->permission($user, PermissionAction::View)
            ?? $this->permissionIn($user, Module::PostSale, PermissionAction::View)
            ?? Response::allow();
    }

    public function viewPostSale(User $user, Tender $tender): Response
    {
        return $this->viewResult($user, $tender);
    }

    public function updateResult(User $user, Tender $tender): Response
    {
        return $this->sameCompany($user, $tender)
            ?? $this->permission($user, PermissionAction::View)
            ?? $this->permissionIn($user, Module::PostSale, PermissionAction::Update)
            ?? Response::allow();
    }
}
