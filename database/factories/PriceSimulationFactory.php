<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\PriceSimulation;
use App\Models\Quote;
use App\Models\TenderItem;
use App\Support\Money;
use App\Support\Pricing\PriceCalculator;
use App\Support\Pricing\PriceInput;
use App\Support\Pricing\PriceResult;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Simulação avulsa com o caso do protótipo (11,20 · 0,80 · 8,5% · 15% · ref 17,90 · 400 un). Os resultados
 * saem SEMPRE do PriceCalculator, a partir das entradas finais (inclusive as trocadas por estados ou
 * argumentos). Estados: standalone(), fromQuote(), forTenderItem(), withReference(), withoutReference().
 * Crie antes do actingAs() (company_id vem do estado).
 *
 * @extends Factory<PriceSimulation>
 */
class PriceSimulationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'cost' => '11.20',
            'freight' => '0.80',
            'tax_pct' => '8.50',
            'margin_pct' => '15.00',
            'reference_price' => '17.90',
            'quantity' => '400.000',
            'final_price' => fn (array $a) => Money::fromCents(self::result($a)->finalCents),
            'net_margin' => fn (array $a) => ($c = self::result($a)->netMarginCents) === null ? null : Money::fromCents($c),
            'worth_it' => fn (array $a) => self::result($a)->verdict?->toBool(),
            'calculation_version' => PriceCalculator::VERSION,
        ];
    }

    public function standalone(): static
    {
        return $this->state(['product_id' => null, 'quote_id' => null, 'tender_item_id' => null]);
    }

    public function withReference(string $price): static
    {
        return $this->state(['reference_price' => $price]);
    }

    public function withoutReference(): static
    {
        return $this->state(['reference_price' => null]);
    }

    /**
     * Custo, frete por unidade (frete total ÷ quantidade, meio-para-cima), tributo e quantidade do orçamento.
     */
    public function fromQuote(Quote $quote): static
    {
        return $this->state(function () use ($quote) {
            $milli = Money::quantityToMilli((string) $quote->reference_quantity) ?? 1000;
            $freight = $quote->freight === null ? 0 : Money::roundDiv(Money::toCents((string) $quote->freight) * 1000, $milli);

            return [
                'company_id' => $quote->company_id,
                'quote_id' => $quote->getKey(),
                'product_id' => $quote->product_id,
                'tender_item_id' => $quote->tender_item_id,
                'cost' => (string) $quote->price,
                'freight' => Money::fromCents($freight),
                'tax_pct' => (string) ($quote->tax_pct ?? '0.00'),
                'quantity' => (string) $quote->reference_quantity,
            ];
        });
    }

    public function forTenderItem(TenderItem $item): static
    {
        return $this->state(fn () => [
            'company_id' => $item->company_id,
            'tender_item_id' => $item->getKey(),
            'product_id' => $item->product_id,
            'quantity' => (string) $item->quantity,
            'reference_price' => $item->reference_price !== null ? (string) $item->reference_price : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $a
     */
    private static function result(array $a): PriceResult
    {
        return PriceCalculator::calculate(PriceInput::fromStrings(
            (string) $a['cost'], (string) $a['freight'], (string) $a['tax_pct'], (string) $a['margin_pct'],
            isset($a['reference_price']) ? (string) $a['reference_price'] : null, (string) $a['quantity'],
        ));
    }
}
