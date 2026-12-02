<?php

namespace App\Policies;

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Models\User;
use App\Services\Permissions\PermissionResolver;
use Illuminate\Auth\Access\Response;

/**
 * Orçamentos: 404 entre empresas, 403 sem a ação do módulo (CompanyScopedPolicy). Solicitar
 * exige também Ver em Produtos e em Fornecedores (P1): sem eles não há o que cotar nem a quem.
 */
class QuotePolicy extends CompanyScopedPolicy
{
    protected function module(): Module
    {
        return Module::Quotes;
    }

    public function create(User $user): Response
    {
        $base = parent::create($user);

        if ($base->denied()) {
            return $base;
        }

        $resolver = app(PermissionResolver::class);

        return $resolver->allows($user, Module::Products, PermissionAction::View) && $resolver->allows($user, Module::Suppliers, PermissionAction::View)
            ? Response::allow()
            : Response::deny(__('quotes.errors.create_needs_views'));
    }
}
