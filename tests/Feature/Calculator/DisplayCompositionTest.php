<?php

use App\Models\Company;
use App\Support\Money;
use App\Support\Pricing\PriceCalculator;
use App\Support\Pricing\PriceInput;

/**
 * A02 (REV11-02): na composição exibida, custo + frete + tributo + margem fecham exatamente com o total mostrado.
 */
it('adds up the displayed parts to the displayed total', function (string $quantity) {
    $r = PriceCalculator::calculate(PriceInput::fromStrings('12.00', '1003.00', '15', '10', null, $quantity));
    $parts = PriceCalculator::displayComposition($r);

    expect($parts)->not->toBeNull()
        ->and($parts['cost'] + $parts['freight'] + $parts['tax'] + $parts['margin'])->toBe($parts['total'])
        ->and($parts['total'])->toBe($r->finalTotalCents)
        ->and($parts['freight'])->toBe(100300);
})->with(['3', '150', '400', '1000', '3000', '7.5']);

it('shows on the page parts that add up to the total shown', function () {
    $company = Company::factory()->create();
    $admin = companyAdminFor($company);
    $r = PriceCalculator::calculate(PriceInput::fromStrings('12.00', '1003.00', '15', '10', null, '150'));
    $parts = PriceCalculator::displayComposition($r);
    $html = $this->actingAs($admin)->post(route('price-simulations.preview'), simulationPayload(['cost' => '12,00', 'freight' => '1003,00', 'tax_pct' => '15', 'margin_pct' => '10', 'reference_price' => '', 'quantity' => '150']))->assertOk()->getContent();

    expect($html)->toContain(Money::format($parts['margin']))->and($html)->toContain(Money::format($parts['total']));
});
