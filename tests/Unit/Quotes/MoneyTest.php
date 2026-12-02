<?php

use App\Support\Money;
use Tests\TestCase;

uses(TestCase::class);

/*
| M3 — aritmética em centavos inteiros (D5), sem float.
*/

it('converts decimals to cents and back without float errors', function () {
    expect(Money::toCents('11.20'))->toBe(1120)
        ->and(Money::toCents('11.2'))->toBe(1120)
        ->and(Money::toCents('0.1'))->toBe(10)
        ->and(Money::toCents('99999999.99'))->toBe(9999999999)
        ->and(Money::fromCents(1120))->toBe('11.20')
        ->and(Money::fromCents(5))->toBe('0.05')
        ->and(Money::fromCents(480000))->toBe('4800.00');
});

it('multiplies cents by a 3-decimal quantity rounding half up', function () {
    expect(Money::multiply(1120, '400.000'))->toBe(448000)
        ->and(Money::multiply(1120, '400'))->toBe(448000)
        ->and(Money::multiply(33, '3'))->toBe(99)
        ->and(Money::multiply(33, '0.5'))->toBe(17)   // 16,5 → 17
        ->and(Money::multiply(1, '0.499'))->toBe(0)
        ->and(Money::multiply(1, '0.500'))->toBe(1)
        ->and(Money::multiply(1000, '12.500'))->toBe(12500)
        ->and(Money::multiply(1120, '0'))->toBe(0);
});

it('returns null instead of a float on integer overflow', function () {
    expect(Money::multiply(PHP_INT_MAX, '2'))->toBeNull()
        ->and(Money::multiply(9999999999, '9999999999.999'))->toBeNull()
        ->and(Money::add(PHP_INT_MAX, 1))->toBeNull()
        ->and(Money::add(100, 50))->toBe(150);
});

it('formats and parses brazilian numbers', function () {
    expect(Money::format(480000))->toBe('R$ 4.800,00')
        ->and(Money::format(5))->toBe('R$ 0,05')
        ->and(Money::format(-1234))->toBe('-R$ 12,34')
        ->and(Money::parse('11,80'))->toBe('11.80')
        ->and(Money::parse('1.234,56'))->toBe('1234.56')
        ->and(Money::parse('11.8'))->toBe('11.8')
        ->and(Money::parse(' 12 '))->toBe('12');
});
