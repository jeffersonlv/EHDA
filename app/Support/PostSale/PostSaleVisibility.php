<?php

namespace App\Support\PostSale;

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Models\User;
use App\Services\Permissions\PermissionResolver;

/**
 * Ponto único das regras de visibilidade do pós-venda (M5b, 3.6; padrão SimulationVisibility): "Margens e valores
 * financeiros" esconde valores de compra, tributo e margens; dado de outro módulo depende do "Ver" daquele
 * módulo. Telas, JSON e prefill só consultam este objeto.
 */
final class PostSaleVisibility
{
    public function __construct(
        public readonly bool $postSale,
        public readonly bool $financials,
        public readonly bool $financialsExport,
        public readonly bool $suppliers,
        public readonly bool $quotes,
        public readonly bool $calculator,
        public readonly bool $products,
    ) {}

    public static function for(User $user): self
    {
        $resolver = app(PermissionResolver::class);

        return new self(
            $resolver->allows($user, Module::PostSale),
            $resolver->allows($user, Module::Financials, PermissionAction::View),
            $resolver->allows($user, Module::Financials, PermissionAction::Export),
            $resolver->allows($user, Module::Suppliers),
            $resolver->allows($user, Module::Quotes),
            $resolver->allows($user, Module::Calculator),
            $resolver->allows($user, Module::Products),
        );
    }
}
