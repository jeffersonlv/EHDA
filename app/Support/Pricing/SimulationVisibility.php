<?php

namespace App\Support\Pricing;

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Models\User;
use App\Services\Permissions\PermissionResolver;

/**
 * Ponto único das regras de visibilidade da calculadora (M4, 3.6; resposta P1): "Margens e valores
 * financeiros" esconde o resultado de margem (a ferramenta de preço continua); dado de outro módulo
 * depende do "Ver" daquele módulo (SEC1-01). Telas, CSV e prefill só consultam este objeto.
 */
final class SimulationVisibility
{
    public function __construct(
        public readonly bool $margins,
        public readonly bool $marginsExport,
        public readonly bool $quotes,
        public readonly bool $tenders,
        public readonly bool $products,
    ) {}

    public static function for(User $user): self
    {
        $resolver = app(PermissionResolver::class);

        return new self(
            $resolver->allows($user, Module::Financials),
            $resolver->allows($user, Module::Financials, PermissionAction::Export),
            $resolver->allows($user, Module::Quotes),
            $resolver->allows($user, Module::Tenders),
            $resolver->allows($user, Module::Products),
        );
    }
}
