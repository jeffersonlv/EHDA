<?php

use App\Support\DecimalQuantity;

it('converts decimal quantities to thousandths', function (string $value, int $expected) {
    expect(DecimalQuantity::toThousandths($value))->toBe($expected);
})->with([
    ['10', 10000],
    ['10.5', 10500],
    ['10.500', 10500],
    ['0.001', 1],
    ['-2.5', -2500],
    [' 7.25 ', 7250],
]);

it('compares quantities without float rounding', function () {
    expect(DecimalQuantity::equals('10.5', '10.500'))->toBeTrue()
        ->and(DecimalQuantity::equals('10.5', '10.501'))->toBeFalse()
        ->and(DecimalQuantity::equals('0', '0.000'))->toBeTrue()
        ->and(DecimalQuantity::equals('99999999999.999', '99999999999.998'))->toBeFalse();
});

it('rejects invalid quantities', function (string $value) {
    DecimalQuantity::toThousandths($value);
})->throws(InvalidArgumentException::class)->with(['1.2345', '', 'abc', '1.2.3', '1,5', '.5']);
