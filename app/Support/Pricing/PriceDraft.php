<?php

namespace App\Support\Pricing;

use App\Models\Quote;
use App\Models\TenderItem;

/**
 * Valores iniciais da calculadora (já no formato de formulário pt-BR) e a origem resolvida.
 */
final class PriceDraft
{
    /**
     * @param  array<string, string>  $values  cost, freight, tax_pct, margin_pct, reference_price, quantity
     * @param  list<string>  $notices
     */
    public function __construct(
        public readonly array $values,
        public readonly ?Quote $quote = null,
        public readonly ?TenderItem $item = null,
        public readonly array $notices = [],
        public readonly ?string $freightHint = null,
        public readonly bool $taxFromQuote = false,
    ) {}
}
