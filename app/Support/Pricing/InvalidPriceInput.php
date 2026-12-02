<?php

namespace App\Support\Pricing;

use InvalidArgumentException;

/**
 * Entrada da calculadora fora das regras (formato, casas decimais, custo ≤ 0, tributo + margem ≥ 100%).
 * $field diz qual campo falhou (cost, freight, tax_pct, margin_pct, reference_price, quantity).
 */
class InvalidPriceInput extends InvalidArgumentException
{
    public function __construct(public readonly string $field, string $message = 'Invalid price input.')
    {
        parent::__construct($message);
    }
}
