<?php

namespace App\Enums;

/**
 * Veredito da simulação (ADR-0007). "Sem veredito" (sem preço de referência) é null, como a coluna worth_it.
 */
enum PriceVerdict: string
{
    case WorthIt = 'worth_it';
    case NotWorthIt = 'not_worth_it';

    public static function fromNullableBool(?bool $worthIt): ?self
    {
        return $worthIt === null ? null : ($worthIt ? self::WorthIt : self::NotWorthIt);
    }

    public function toBool(): bool
    {
        return $this === self::WorthIt;
    }

    public function label(): string
    {
        return __('price_simulations.'.$this->value);
    }

    public function badgeClass(): string
    {
        return $this === self::WorthIt ? 'badge-success' : 'badge-danger';
    }
}
