<?php

namespace App\Support\Quotes;

use App\Enums\Module;
use App\Models\User;
use App\Services\Permissions\PermissionResolver;
use Illuminate\Support\Facades\Route;

/**
 * Ponto único da regra "dado de outro módulo depende do Ver daquele módulo" (M1, SEC1-01; plano 3.6).
 * Telas, CSV e requests só consultam este objeto. Preço, frete e custo total são cotação, visíveis
 * com "Ver Orçamentos" (P2); se o cliente pedir para tratá-los como financeiros, a troca é aqui.
 */
final class QuoteVisibility
{
    public function __construct(
        public readonly bool $suppliers,
        public readonly bool $products,
        public readonly bool $tenders,
        public readonly bool $calculator,
    ) {}

    public static function for(User $user): self
    {
        $resolver = app(PermissionResolver::class);

        return new self(
            $resolver->allows($user, Module::Suppliers),
            $resolver->allows($user, Module::Products),
            $resolver->allows($user, Module::Tenders),
            $resolver->allows($user, Module::Calculator),
        );
    }

    /**
     * "Simular" só com Ver na Calculadora e quando a rota do M4 existir.
     */
    public function canSimulate(): bool
    {
        return $this->calculator && Route::has('price-simulations.index');
    }
}
