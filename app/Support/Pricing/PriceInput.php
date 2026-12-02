<?php

namespace App\Support\Pricing;

use App\Support\Money;

/**
 * Entrada da calculadora em inteiros: centavos, centésimos de ponto percentual (bp) e milésimos.
 */
final class PriceInput
{
    public function __construct(
        public readonly int $costCents,
        public readonly int $freightCents,
        public readonly int $taxBp,
        public readonly int $marginBp,
        public readonly ?int $referenceCents,
        public readonly int $quantityMilli,
    ) {}

    /**
     * Textos pt-BR ou do banco ("11,20", "11.20", "8.5"). Casas demais ou formato inválido ⇒ InvalidPriceInput.
     * Só as regras da fórmula são checadas aqui (limites de cadastro ficam no Form Request).
     */
    public static function fromStrings(string $cost, string $freight, string $taxPct, string $marginPct, ?string $referencePrice, string $quantity): self
    {
        $reference = $referencePrice === null || trim($referencePrice) === ''
            ? null
            : (Money::scaled(Money::parse($referencePrice), 2) ?? throw new InvalidPriceInput('reference_price'));

        return new self(
            Money::scaled(Money::parse($cost), 2) ?? throw new InvalidPriceInput('cost'),
            Money::scaled(Money::parse($freight), 2) ?? throw new InvalidPriceInput('freight'),
            Money::percentToBasisPoints($taxPct) ?? throw new InvalidPriceInput('tax_pct'),
            Money::percentToBasisPoints($marginPct) ?? throw new InvalidPriceInput('margin_pct'),
            $reference,
            Money::quantityToMilli($quantity) ?? throw new InvalidPriceInput('quantity'),
        );
    }
}
