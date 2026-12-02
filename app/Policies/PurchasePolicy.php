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

    public function delete(User $user, Model $model): Response
    {
        $base = parent::delete($user, $model);

        return $base->denied() ? $base : ($this->permissionIn($user, Module::Financials, PermissionAction::View) ?? Response::allow());
    }
}
