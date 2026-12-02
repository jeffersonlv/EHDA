<?php

use App\Support\Pricing\InvalidPriceInput;
use App\Support\Pricing\PriceCalculator;
use App\Support\Pricing\PriceInput;
use App\Support\Pricing\PriceOutOfRange;

dataset('price cases', function () {
    $cases = json_decode(file_get_contents(dirname(__DIR__, 2).'/Fixtures/price-calculator-cases.json'), true)['cases'];

    return collect($cases)->mapWithKeys(fn (array $case) => [$case['name'] => [$case]])->all();
});

it('calcula conforme o caso', function (array $case) {
    $make = fn () => PriceCalculator::calculate(PriceInput::fromStrings(
        $case['input']['cost'],
        $case['input']['freight'],
        $case['input']['tax_pct'],
        $case['input']['margin_pct'],
        $case['input']['reference_price'],
        $case['input']['quantity'],
    ));

    if (isset($case['expected']['error'])) {
        expect($make)->toThrow($case['expected']['error'] === 'invalid_input' ? InvalidPriceInput::class : PriceOutOfRange::class);

        return;
    }

    $result = $make();
    $expected = $case['expected'];

    expect($result->finalCents)->toBe($expected['final_cents'])
        ->and($result->taxAtFinalCents)->toBe($expected['tax_at_final_cents'])
        ->and($result->marginAtFinalCents)->toBe($expected['margin_at_final_cents'])
        ->and($result->finalTotalCents)->toBe($expected['final_total_cents'])
        ->and($result->taxAtReferenceCents)->toBe($expected['tax_at_reference_cents'])
        ->and($result->netMarginCents)->toBe($expected['net_margin_cents'])
        ->and($result->netMarginBp)->toBe($expected['net_margin_bp'])
        ->and($result->netMarginTotalCents)->toBe($expected['net_margin_total_cents'])
        ->and($result->verdict?->value)->toBe($expected['verdict']);
})->with('price cases');
