<?php

namespace App\Policies;

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Compras (M5b, 3.4/P7): 404 entre empresas, 403 sem a ação em "Resultado e pós-venda" E sem "Ver" em
 * "Margens e valores financeiros" (a compra é um registro de valor de compra). Criar também exige "Ver" em
 * Fornecedores (o fornecedor é obrigatório).
 */
class PurchasePolicy extends CompanyScopedPolicy
{
    protected function module(): Module
    {
        return Module::PostSale;
    }

    public function create(User $user): Response
    {
        $base = parent::create($user);

        return $base->denied() ? $base : ($this->permissionIn($user, Module::Financials, PermissionAction::View)
            ?? $this->permissionIn($user, Module::Suppliers, PermissionAction::View)
            ?? Response::allow());
    }

    public function update(User $user, Model $model): Response
    {
        $base = parent::update($user, $model);

        return $base->denied() ? $base : ($this->permissionIn($user, Module::Financials, PermissionAction::View) ?? Response::allow());
    }

    /**
     * "Marcar como recebida" (M6a, P2): Ver em Editais + Editar em Resultado e pós-venda; não exige "Margens", porque
     * não toca valor de compra (a tela só mostra a data de entrega).
     */
    public function markReceived(User $user, Model $model): Response
    {
        return $this->sameCompany($user, $model)
            ?? $this->permission($user, PermissionAction::Update)
            ?? $this->permissionIn($user, Module::Tenders, PermissionAction::View)
            ?? Response::allow();
    }

    public function delete(User $user, Model $model): Response
    {
        $base = parent::delete($user, $model);

        return $base->denied() ? $base : ($this->permissionIn($user, Module::Financials, PermissionAction::View) ?? Response::allow());
    }
}
